<?php
declare(strict_types=1);
namespace App\Core;

final class MarketplacePayments
{
    public const WEBHOOK='/marketplace/payments/stripe/webhook';

    public static function configuration(bool $secrets=false): array
    {
        $config=['provider'=>Settings::get('marketplace_payment_provider','disabled'),
            'mode'=>Settings::get('marketplace_payment_mode','test'),
            'bank_instructions'=>Settings::get('marketplace_bank_instructions'),
            'secret_saved'=>Settings::get('marketplace_stripe_secret')!=='',
            'webhook_saved'=>Settings::get('marketplace_stripe_webhook')!==''];
        if ($secrets) {
            $config['secret']=SecretStore::open(Settings::get('marketplace_stripe_secret'));
            $config['webhook']=SecretStore::open(Settings::get('marketplace_stripe_webhook'));
        }
        return $config;
    }

    public static function save(array $fields): void
    {
        $provider=ConsoleView::field($fields,'payment_provider',24);
        $mode=ConsoleView::field($fields,'payment_mode',8);
        if (!in_array($provider,['disabled','stripe','bank_transfer'],true) || !in_array($mode,['test','live'],true)) throw new \InvalidArgumentException('Selecciona un método y un entorno válidos.');
        $secret=ConsoleView::field($fields,'stripe_secret',255);
        $webhook=ConsoleView::field($fields,'stripe_webhook',255);
        $bank=$fields['bank_instructions']??'';
        if (!is_string($bank) || !mb_check_encoding($bank,'UTF-8') || strlen($bank)>1500 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$bank)) throw new \InvalidArgumentException('Revisa las instrucciones bancarias.');
        $bank=trim($bank);
        if ($secret!=='' && !preg_match('/^(?:sk|rk)_'.$mode.'_[A-Za-z0-9]{16,220}$/D',$secret)) throw new \InvalidArgumentException('La clave de Stripe no coincide con el entorno seleccionado.');
        if ($webhook!=='' && !preg_match('/^whsec_[A-Za-z0-9]{16,220}$/D',$webhook)) throw new \InvalidArgumentException('Revisa la clave de firma del webhook.');
        $pdo=Database::getInstance()->getConnection();$pdo->beginTransaction();
        try {
            self::lockConfiguration();$old=self::configuration(true);
            $busy=Database::getInstance()->fetch("SELECT payment_provider,payment_mode FROM goldensite_marketplace_reservations WHERE payment_status IN ('preparing','pending','review') OR (payment_status='paid' AND settlement_status<>'paid') LIMIT 1");
            if ($busy && (($provider!=='disabled' && $busy['payment_provider']!==$provider) || $busy['payment_mode']!==$mode || $secret!=='' || $webhook!=='' || $old['bank_instructions']!==$bank)) {
                throw new \InvalidArgumentException('Hay pagos o liquidaciones abiertos. Concílialos antes de cambiar la cuenta o el método.');
            }
            $effective=$secret!==''?$secret:$old['secret'];
            if ($provider==='stripe' && (!preg_match('/^(?:sk|rk)_'.$mode.'_[A-Za-z0-9]{16,220}$/D',$effective) || ($webhook==='' && $old['webhook']===''))) throw new \InvalidArgumentException('Configura la clave privada y la firma del webhook de Stripe.');
            if ($provider==='bank_transfer' && $bank==='') throw new \InvalidArgumentException('Indica las instrucciones bancarias que verá el comprador.');
            if ($provider==='stripe' && $mode==='live' && ($fields['live_acknowledged']??'')!=='1') throw new \InvalidArgumentException('Confirma que tu cuenta está habilitada para este modelo comercial antes de activar cobros reales.');
            $values=['marketplace_payment_provider'=>$provider,'marketplace_payment_mode'=>$mode,'marketplace_bank_instructions'=>$bank];
            if ($secret!=='') $values['marketplace_stripe_secret']=SecretStore::seal($secret);
            if ($webhook!=='') $values['marketplace_stripe_webhook']=SecretStore::seal($webhook);
            Settings::writeMany($values);$pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();Settings::reset();throw $error; }
    }

    private static function lockConfiguration(): void
    {
        Database::getInstance()->fetch("SELECT setting_value FROM settings WHERE setting_key='marketplace_payment_provider' FOR UPDATE");
        Settings::reset();
    }

    public static function start(int $id,int $buyer,?StripeCheckout $gateway=null): ?string
    {
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            self::lockConfiguration();$config=self::configuration(true);
            if (!in_array($config['provider'],['stripe','bank_transfer'],true)) throw new \InvalidArgumentException('Los pagos todavía no están habilitados.');
            $row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? AND buyer_id=? FOR UPDATE',[$id,$buyer]);
            if (!$row || $row['status']!=='pending' || !in_array($row['payment_status'],['unpaid','preparing','pending'],true)) throw new \InvalidArgumentException('Esta reserva no admite iniciar otro pago.');
            if ($config['provider']==='stripe' && ((int)$row['total_cents']<50 || (int)$row['total_cents']>99999999)) throw new \InvalidArgumentException('Stripe admite en este catálogo importes entre USD 0.50 y USD 999999.99.');
            if ($row['payment_status']==='preparing' && (!$row['payment_started_at'] || strtotime($row['payment_started_at'].' UTC')<time()-79200)) throw new \InvalidArgumentException('El intento requiere conciliación con el proveedor antes de reintentarlo. Contacta con la administración.');
            if ($row['payment_status']==='unpaid') {
                $quote=MarketplaceCommission::quote((int)$row['total_cents'],MarketplaceCommission::rate(Settings::get('marketplace_commission_percent','0.00')));
                $row['payment_token']=bin2hex(random_bytes(16));
                $row['payment_provider']=$config['provider'];$row['payment_mode']=$config['mode'];
                $db->execute("UPDATE goldensite_marketplace_reservations SET payment_started_at=UTC_TIMESTAMP(),payment_status=?,payment_provider=?,payment_mode=?,payment_token=?,commission_bps=?,platform_commission_cents=?,vendor_earnings_cents=? WHERE id=?",
                    [$config['provider']==='stripe'?'preparing':'pending',$config['provider'],$config['mode'],$row['payment_token'],$quote['commission_bps'],$quote['platform_commission_cents'],$quote['vendor_earnings_cents'],$id]);
            } elseif ($row['payment_provider']!==$config['provider'] || $row['payment_mode']!==$config['mode']) throw new \InvalidArgumentException('La configuración de este pago requiere revisión.');
            $pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
        if ($config['provider']==='bank_transfer') return null;
        if ($row['payment_url']) return $row['payment_url'];
        $session=($gateway??new StripeCheckout())->create($row,$config);
        // The signed webhook can arrive before the API response; never downgrade it.
        $db->execute("UPDATE goldensite_marketplace_reservations SET payment_reference=COALESCE(payment_reference,?),payment_url=?,payment_status=CASE WHEN payment_status='preparing' THEN 'pending' ELSE payment_status END WHERE id=? AND payment_token=?",
            [$session['id'],$session['url'],$id,$row['payment_token']]);
        return $session['url'];
    }

    public static function receive(string $body,string $signature): void
    {
        $config=self::configuration(true);$event=StripeCheckout::event($body,$signature,$config['webhook']);
        $object=$event['data']['object'];$type=$event['type'];
        $checkout=in_array($type,['checkout.session.completed','checkout.session.expired','checkout.session.async_payment_succeeded','checkout.session.async_payment_failed'],true);
        $review=in_array($type,['charge.refunded','charge.dispute.created'],true);
        if (!$checkout && !$review) return;
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            $intent=$object['payment_intent']??null;$mode=$event['livemode']?'live':'test';$needsReview=false;
            if (is_string($intent) && preg_match('/^pi_[A-Za-z0-9_]{8,190}$/D',$intent)
                && ($review || ($object['payment_status']??null)==='paid')) {
                // Retain refund/dispute evidence even when it precedes the successful checkout event.
                $db->execute('INSERT IGNORE INTO goldensite_marketplace_payment_checks (payment_intent,payment_mode,needs_review) VALUES (?,?,0)',[$intent,$mode]);
                $check=$db->fetch('SELECT needs_review FROM goldensite_marketplace_payment_checks WHERE payment_intent=? AND payment_mode=? FOR UPDATE',[$intent,$mode]);
                $needsReview=$review || (int)$check['needs_review']===1;
                if ($review) $db->execute('UPDATE goldensite_marketplace_payment_checks SET needs_review=1 WHERE payment_intent=? AND payment_mode=?',[$intent,$mode]);
            }
            if ($checkout) {
                $id=filter_var($object['client_reference_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                $row=$id?$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$id]):null;
                if (!$row || !$row['payment_token']) { $pdo->commit();return; }
                if (($object['metadata']['payment_token']??null)!==$row['payment_token']
                    || ($object['metadata']['reservation_id']??null)!==(string)$row['id']
                    || ($object['amount_total']??null)!==(int)$row['total_cents'] || ($object['currency']??null)!=='usd'
                    || !is_string($object['id']??null) || !preg_match('/^cs_[A-Za-z0-9_]{8,190}$/D',$object['id'])
                    || ($row['payment_reference']!==null && $row['payment_reference']!==$object['id'])) throw new \InvalidArgumentException('El evento no coincide con la reserva.');
            } else {
                $intent=$object['payment_intent']??null;
                if (!is_string($intent)) { $pdo->commit();return; }
                $row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE payment_provider=? AND payment_intent=? FOR UPDATE',['stripe',$intent]);
                if (!$row) { $pdo->commit();return; }
            }
            if ($row['payment_provider']!=='stripe' || $event['livemode']!==($row['payment_mode']==='live')) throw new \InvalidArgumentException('Entorno de pago incorrecto.');
            if ($review) {
                $db->execute("UPDATE goldensite_marketplace_reservations SET payment_status='review' WHERE id=?",[$row['id']]);
            } elseif (in_array($type,['checkout.session.completed','checkout.session.async_payment_succeeded'],true) && ($object['payment_status']??null)==='paid') {
                if ($row['payment_status']==='review') { $pdo->commit();return; }
                $intent=$object['payment_intent']??null;
                if (!is_string($intent) || !preg_match('/^pi_[A-Za-z0-9_]{8,190}$/D',$intent)) throw new \InvalidArgumentException('Pago sin identificador válido.');
                $db->execute("UPDATE goldensite_marketplace_reservations SET payment_status=?,payment_reference=?,payment_intent=?,payment_verified_at=COALESCE(payment_verified_at,CURRENT_TIMESTAMP) WHERE id=?",[$needsReview?'review':'paid',$object['id'],$intent,$row['id']]);
            } elseif (in_array($type,['checkout.session.expired','checkout.session.async_payment_failed'],true) && in_array($row['payment_status'],['preparing','pending'],true)) {
                $db->execute("UPDATE goldensite_marketplace_reservations SET payment_status='unpaid',payment_reference=NULL,payment_token=NULL,payment_url=NULL WHERE id=?",[$row['id']]);
            }
            $pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }

    public static function confirmDelivery(int $id,int $buyer): void
    {
        $db=Database::getInstance();
        $db->execute("UPDATE goldensite_marketplace_reservations SET delivery_confirmed_at=COALESCE(delivery_confirmed_at,CURRENT_TIMESTAMP),settlement_status='ready' WHERE id=? AND buyer_id=? AND status='fulfilled' AND payment_status='paid' AND settlement_status='held'",[$id,$buyer]);
    }

    public static function recordManual(int $id,string $action,string $reference): void
    {
        if ($reference==='' || mb_strlen($reference)>191 || preg_match('/[\x00-\x1f]/',$reference)) throw new \InvalidArgumentException('Indica una referencia bancaria válida.');
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            $row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$id]);
            if (!$row) throw new \InvalidArgumentException('Reserva inexistente.');
            if ($action==='confirm_bank' && $row['payment_provider']==='bank_transfer' && $row['payment_status']==='pending' && $row['status']==='pending') {
                $db->execute("UPDATE goldensite_marketplace_reservations SET payment_status='paid',payment_reference=?,payment_verified_at=CURRENT_TIMESTAMP WHERE id=?",[$reference,$id]);
            } elseif ($action==='record_settlement' && $row['payment_status']==='paid' && $row['settlement_status']==='ready' && $row['delivery_confirmed_at']!==null) {
                $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='paid',settlement_reference=? WHERE id=?",[$reference,$id]);
            } else throw new \InvalidArgumentException('La operación ya se registró o el pago no está listo.');
            $pdo->commit();
        } catch (\Throwable $error) {
            $pdo->rollBack();
            if ($error instanceof \PDOException && (int)($error->errorInfo[1]??0)===1062) throw new \InvalidArgumentException('Esta referencia de pago ya está registrada. No se confirmó otro ingreso.');
            throw $error;
        }
    }
}
