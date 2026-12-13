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
        $fields=['mode'=>'payment','client_reference_id'=>(string)$order['id'],
            'success_url'=>$origin.'/marketplace?tab=orders&payment_return=1',
            'cancel_url'=>$origin.'/marketplace?tab=orders',
            'line_items'=>[['price_data'=>['currency'=>'usd','unit_amount'=>(int)$order['total_cents'],
                'product_data'=>['name'=>'Reserva #'.$order['id'].' · '.$order['product_title']]],'quantity'=>1]],
            'metadata'=>['reservation_id'=>(string)$order['id'],'payment_token'=>$order['payment_token']],
            'payment_intent_data'=>['transfer_group'=>'marketplace_'.$order['payment_token']]];
        $headers=['Authorization: Bearer '.$configuration['secret'],'Idempotency-Key: marketplace-'.$order['payment_token'],
            'Stripe-Version: 2026-11-18.endive'];
        $response=$this->transport!==null?($this->transport)('https://api.stripe.com/v1/checkout/sessions',$fields,$headers)
            :SafeHttp::postFormResponse('https://api.stripe.com/v1/checkout/sessions',$fields,$headers,15);
        if ($response['status']<200 || $response['status']>=300) throw new \RuntimeException('No se pudo iniciar el pago. Puedes reintentarlo sin crear otro cargo.');
        try { $session=json_decode($response['body'],true,32,JSON_THROW_ON_ERROR); } catch (\JsonException) { throw new \RuntimeException('El proveedor devolvió una respuesta inválida.'); }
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
}
