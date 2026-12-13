<?php
declare(strict_types=1);
namespace App\Core;

final class StripeCheckout
{
    private ?\Closure $transport;
    public function __construct(?callable $transport=null) { $this->transport=$transport===null?null:\Closure::fromCallable($transport); }

    public function create(array $order,array $configuration): array
    {
        $origin=rtrim(Environment::get('APP_URL'),'/');
        $parts=parse_url($origin);
        $local=$configuration['mode']==='test' && in_array($parts['host']??'', ['127.0.0.1','localhost','::1'],true);
        if (!$parts || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (($parts['scheme']??'')!=='https' && !($local && ($parts['scheme']??'')==='http'))) {
            throw new \InvalidArgumentException('Configura una URL HTTPS del sitio antes de cobrar. HTTP solo se admite en pruebas locales.');
        }
        $threeDS=$configuration['three_d_secure']??'automatic';
        if (!in_array($threeDS,['automatic','any','challenge'],true)) throw new \InvalidArgumentException('La política de 3D Secure requiere revisión.');
        $fields=['mode'=>'payment','client_reference_id'=>(string)$order['id'],
            'payment_method_options'=>['card'=>['request_three_d_secure'=>$threeDS]],
            'success_url'=>$origin.'/marketplace?tab=orders&payment_return=1',
            'cancel_url'=>$origin.'/marketplace?tab=orders',
            'line_items'=>[['price_data'=>['currency'=>'usd','unit_amount'=>(int)$order['total_cents'],
                'product_data'=>['name'=>'Reserva #'.$order['id'].' · '.$order['product_title']]],'quantity'=>1]],
            'metadata'=>['reservation_id'=>(string)$order['id'],'payment_token'=>$order['payment_token']],
            'payment_intent_data'=>['transfer_group'=>'marketplace_'.$order['payment_token']]];
        $session=$this->request('/v1/checkout/sessions',$configuration,'POST',$fields,'marketplace-'.$order['payment_token']);
        $url=$session['url']??'';$parts=is_string($url)?parse_url($url):false;
        if (!is_string($session['id']??null) || !preg_match('/^cs_(?:test_|live_)?[a-zA-Z0-9_]{8,190}$/D',$session['id'])
            || !$parts || ($parts['scheme']??'')!=='https' || ($parts['host']??'')!=='checkout.stripe.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || ($session['client_reference_id']??null)!==(string)$order['id']
            || ($session['amount_total']??null)!==(int)$order['total_cents'] || ($session['currency']??null)!=='usd'
            || ($session['livemode']??null)!==($configuration['mode']==='live')) {
            throw new \RuntimeException('No se pudo validar la sesión del proveedor. No se modificó el estado del cobro.');
        }
        return ['id'=>$session['id'],'url'=>$url];
    }

    public static function event(string $body,string $signature,string $secret,?int $now=null): array
    {
        if (strlen($body)>65536 || strlen($signature)>2048 || $secret==='' || !preg_match('/(?:^|,)t=([0-9]{10})(?:,|$)/D',$signature,$m)
            || abs(($now??time())-(int)$m[1])>300) throw new \InvalidArgumentException('Firma de pago inválida.');
        preg_match_all('/(?:^|,)v1=([a-f0-9]{64})(?=,|$)/D',$signature,$signatures);
        $expected=hash_hmac('sha256',$m[1].'.'.$body,$secret);$valid=false;
        foreach($signatures[1] as $value) $valid=hash_equals($expected,$value)||$valid;
        if (!$valid) throw new \InvalidArgumentException('Firma de pago inválida.');
        try { $event=json_decode($body,true,32,JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new \InvalidArgumentException('Evento de pago inválido.'); }
        if (!is_array($event) || !is_string($event['type']??null) || !is_array($event['data']['object']??null) || !is_bool($event['livemode']??null)) throw new \InvalidArgumentException('Evento de pago inválido.');
        return $event;
    }

    public function retrieve(string $id,array $configuration): array
    {
        if (!preg_match('/^cs_[A-Za-z0-9_]{8,190}$/D',$id)) throw new \InvalidArgumentException('Introduce el identificador de sesión de Stripe, no una URL.');
        try {
            $session=$this->request('/v1/checkout/sessions/'.$id.'?expand%5B%5D=payment_intent.latest_charge',$configuration,'GET');
        } catch (\Throwable $error) { throw new \RuntimeException('No se pudo consultar la sesión en Stripe. El pago conserva su estado.'); }
        if (!is_array($session) || ($session['id']??null)!==$id || ($session['object']??null)!=='checkout.session'
            || !is_bool($session['livemode']??null) || !in_array($session['status']??null,['open','complete','expired'],true)) throw new \RuntimeException('Stripe devolvió una sesión no válida.');
        return $session;
    }

    public function account(string $id,array $configuration): array
    {
        if (!preg_match('/^acct_[A-Za-z0-9]{8,100}$/D',$id)) throw new \InvalidArgumentException('Indica una cuenta conectada válida de Stripe.');
        $account=$this->request('/v1/accounts/'.$id,$configuration,'GET');
        if (($account['id']??null)!==$id || ($account['object']??null)!=='account'
            || ($account['capabilities']['transfers']??null)!=='active' || ($account['payouts_enabled']??null)!==true
            || ($account['details_submitted']??null)!==true) throw new \InvalidArgumentException('La cuenta conectada todavía no está habilitada para recibir liquidaciones.');
        return $account;
    }

    public function transfer(array $order,array $configuration,string $charge): array
    {
        return $this->request('/v1/transfers',$configuration,'POST',[
            'amount'=>(int)$order['vendor_earnings_cents'],'currency'=>'usd','destination'=>$order['settlement_destination'],
            'source_transaction'=>$charge,'transfer_group'=>'marketplace_'.$order['payment_token'],
            'metadata'=>['reservation_id'=>(string)$order['id'],'settlement_key'=>$order['settlement_key']]],'marketplace-settlement-'.$order['settlement_key']);
    }

    public function retrieveTransfer(string $id,array $configuration): array
    {
        if (!preg_match('/^tr_[A-Za-z0-9_]{8,190}$/D',$id)) throw new \InvalidArgumentException('Indica el identificador de transferencia de Stripe.');
        return $this->request('/v1/transfers/'.$id,$configuration,'GET');
    }

    public function reverseTransfer(array $row,array $reversal,array $configuration): array
    {
        if (!preg_match('/^tr_[A-Za-z0-9_]{8,190}$/D',$row['settlement_reference'])) throw new \InvalidArgumentException('Transferencia no válida.');
        return $this->request('/v1/transfers/'.$row['settlement_reference'].'/reversals',$configuration,'POST',[
            'amount'=>(int)$reversal['amount_cents'],'metadata'=>['reservation_id'=>(string)$row['id'],'reversal_key'=>$reversal['id']]],'marketplace-reversal-'.$reversal['id']);
    }

    public function retrieveReversal(string $transfer,string $reference,array $configuration): array
    {
        if (!preg_match('/^tr_[A-Za-z0-9_]{8,190}$/D',$transfer) || !preg_match('/^trr_[A-Za-z0-9_]{8,190}$/D',$reference)) throw new \InvalidArgumentException('Indica una referencia de reversión válida.');
        return $this->request('/v1/transfers/'.$transfer.'/reversals/'.$reference,$configuration,'GET');
    }

    private function request(string $path,array $configuration,string $method,array $fields=[],?string $idempotency=null): array
    {
        $url='https://api.stripe.com'.$path;
        $headers=['Authorization: Bearer '.$configuration['secret'],'Stripe-Version: 2026-11-18.endive'];
        if ($idempotency!==null) $headers[]='Idempotency-Key: '.$idempotency;
        try {
            $response=$this->transport!==null?($this->transport)($url,$fields,$headers,$method)
                :($method==='GET'?SafeHttp::getJsonResponse($url,$headers,15):SafeHttp::postFormResponse($url,$fields,$headers,15));
            if ($response['status']<200 || $response['status']>=300) throw new \RuntimeException('Respuesta no confirmada.');
            $data=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new \RuntimeException('Respuesta inválida.');
            return $data;
        } catch (\Throwable $error) { throw new \RuntimeException('Stripe no confirmó la solicitud. Consulta su estado antes de iniciar otra operación.'); }
    }
}
