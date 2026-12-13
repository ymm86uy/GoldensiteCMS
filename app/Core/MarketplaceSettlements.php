<?php
declare(strict_types=1);
namespace App\Core;

/** Marketplace settlement rules; scheduling and leases belong to the existing ModuleJobs queue. */
final class MarketplaceSettlements
{
    public static function saveAccount(int $vendor,string $account,?StripeCheckout $gateway=null): void
    {
        $config=MarketplacePayments::configuration(true);
        if ($config['provider']!=='stripe' || $config['secret']==='') throw new \InvalidArgumentException('Configura Stripe antes de vincular al vendedor.');
        ($gateway??new StripeCheckout())->account($account,$config);
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            MarketplacePayments::lockConfiguration();$current=MarketplacePayments::configuration(true);
            if ($current['provider']!=='stripe' || $current['mode']!==$config['mode'] || !hash_equals($current['secret'],$config['secret'])) throw new \InvalidArgumentException('La configuración cambió durante la comprobación. Repite la vinculación.');
            if (!$db->fetch('SELECT id FROM goldensite_vendors WHERE id=? FOR UPDATE',[$vendor])) throw new \InvalidArgumentException('Vendedor inexistente.');
            if ($db->fetch("SELECT id FROM goldensite_marketplace_reservations WHERE vendor_id=? AND settlement_key IS NOT NULL AND settlement_status NOT IN ('paid','not_due') LIMIT 1",[$vendor])) throw new \InvalidArgumentException('Hay liquidaciones abiertas. No se puede cambiar su destinatario.');
            $method='stripe_'.$config['mode'];$rows=$db->fetchAll('SELECT id FROM goldensite_vendor_payout_accounts WHERE vendor_id=? AND payout_method=? FOR UPDATE',[$vendor,$method]);
            if (count($rows)>1) throw new \InvalidArgumentException('Revisa las cuentas duplicadas antes de vincular una liquidación.');
            if ($rows) $db->execute('UPDATE goldensite_vendor_payout_accounts SET account_details=? WHERE id=?',[$account,$rows[0]['id']]);
            else $db->execute('INSERT INTO goldensite_vendor_payout_accounts (vendor_id,payout_method,account_details) VALUES (?,?,?)',[$vendor,$method,$account]);
            $pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }

    /** Called inside the delivery-confirmation transaction. No network or money movement. */
    public static function enqueue(array $row,array $config): void
    {
        $db=Database::getInstance();
        if ($row['settlement_key']!==null) return;
        $net=(int)$row['vendor_earnings_cents'];
        if ($row['vendor_earnings_cents']===null || $net<0 || $net+(int)$row['platform_commission_cents']!==(int)$row['total_cents']) throw new \InvalidArgumentException('Los importes de la liquidación requieren revisión.');
        if ($net===0) { $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='not_due' WHERE id=?",[$row['id']]);return; }
        $db->fetch('SELECT id FROM goldensite_vendors WHERE id=? FOR UPDATE',[$row['vendor_id']]);
        $accounts=$db->fetchAll('SELECT account_details FROM goldensite_vendor_payout_accounts WHERE vendor_id=? AND payout_method=? FOR UPDATE',[$row['vendor_id'],'stripe_'.$row['payment_mode']]);
        if (count($accounts)!==1 || !preg_match('/^acct_[A-Za-z0-9]{8,100}$/D',$accounts[0]['account_details'])) {
            $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='blocked' WHERE id=?",[$row['id']]);return;
        }
        $key=bin2hex(random_bytes(16));
        $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='queued',settlement_key=?,settlement_destination=? WHERE id=?",[$key,$accounts[0]['account_details'],$row['id']]);
        ModuleJobs::enqueue('marketplace','marketplace_settle',(string)$row['id'],['reservation_id'=>(int)$row['id'],'key'=>$key],0,'marketplace-settlements');
    }

    private static function sourceCharge(array $session,array $row): string
    {
        MarketplacePayments::assertSession($session,$row,$session['livemode']);
        $intent=$session['payment_intent']??null;$charge=is_array($intent)?($intent['latest_charge']??null):null;
        if (($session['payment_status']??null)!=='paid' || !is_array($intent) || ($intent['id']??null)!==$row['payment_intent']
            || !is_array($charge) || !is_string($charge['id']??null) || !preg_match('/^ch_[A-Za-z0-9_]{8,190}$/D',$charge['id'])
            || ($charge['amount_refunded']??null)!==0 || ($charge['disputed']??null)!==false || ($charge['paid']??null)!==true
            || ($charge['captured']??null)!==true || ($charge['amount']??null)!==(int)$row['total_cents']) throw new \InvalidArgumentException('El cargo no permite liquidar: requiere revisión.');
        return $charge['id'];
    }

    public static function resume(int $id): void
    {
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            MarketplacePayments::lockConfiguration();$config=MarketplacePayments::configuration();
            $row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$id]);
            if (!$config['automatic_settlement'] || $config['provider']!=='stripe' || !$row || $row['payment_provider']!=='stripe'
                || $row['payment_status']!=='paid' || $row['status']!=='fulfilled' || $row['delivery_confirmed_at']===null
                || !in_array($row['settlement_status'],['blocked','queued'],true) || $row['settlement_attempted_at']!==null) throw new \InvalidArgumentException('Este intento requiere conciliación; no se reenviará automáticamente.');
            if ($row['settlement_key']===null) self::enqueue($row,$config);
            else {
                $job=ModuleJobs::enqueue('marketplace','marketplace_settle',(string)$id,['reservation_id'=>$id,'key'=>$row['settlement_key']],0,'marketplace-settlements');
                $db->execute("UPDATE goldensite_module_jobs SET state='queued',attempts=0,run_at=UNIX_TIMESTAMP(),lease_token=NULL,finished_at=NULL WHERE id=? AND state IN ('cancelled','failed','uncertain')",[$job]);
                if ((int)$pdo->query('SELECT ROW_COUNT()')->fetchColumn()!==1) throw new \InvalidArgumentException('La tarea ya está preparada o en ejecución.');
                $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='queued' WHERE id=?",[$id]);
            }
            $fresh=$db->fetch('SELECT settlement_status FROM goldensite_marketplace_reservations WHERE id=?',[$id]);
            if ($fresh['settlement_status']==='blocked') throw new \InvalidArgumentException('Vincula primero la cuenta conectada del vendedor.');
            $pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }

    private static function lockRow(array $snapshot): array
    {
        $db=Database::getInstance();
        $db->execute('INSERT IGNORE INTO goldensite_marketplace_payment_checks (payment_intent,payment_mode,needs_review) VALUES (?,?,0)',[$snapshot['payment_intent'],$snapshot['payment_mode']]);
        $check=$db->fetch('SELECT needs_review FROM goldensite_marketplace_payment_checks WHERE payment_intent=? AND payment_mode=? FOR UPDATE',[$snapshot['payment_intent'],$snapshot['payment_mode']]);
        $row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$snapshot['id']]);
        $vendor=$row?$db->fetch('SELECT status FROM goldensite_vendors WHERE id=? FOR UPDATE',[$row['vendor_id']]):null;
        if (!$row || (int)$check['needs_review']!==0 || ($vendor['status']??'')!=='active' || $row['payment_status']!=='paid'
            || $row['status']!=='fulfilled' || $row['delivery_confirmed_at']===null || $row['settlement_key']!==$snapshot['settlement_key']
            || $row['settlement_destination']!==$snapshot['settlement_destination'] || $row['payment_intent']!==$snapshot['payment_intent']
            || $row['payment_reference']!==$snapshot['payment_reference'] || $row['vendor_earnings_cents']!==$snapshot['vendor_earnings_cents']) throw new \InvalidArgumentException('La liquidación no está habilitada.');
        return $row;
    }

    public static function deliver(array $payload,?callable $transport=null): ?bool
    {
        if (PHP_SAPI!=='cli') throw new \LogicException('Las liquidaciones automáticas solo se procesan desde el trabajador.');
        $db=Database::getInstance();$id=filter_var($payload['reservation_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $row=$id?$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=?',[$id]):null;
        if (!$row || !is_string($payload['key']??null) || $row['settlement_key']!==$payload['key']) return null;
        if ($row['settlement_status']==='paid') return true;
        Settings::reset();$config=MarketplacePayments::configuration(true);
        if (!$config['automatic_settlement'] || $config['provider']!=='stripe' || $config['mode']!==$row['payment_mode']) return false;
        if ($row['settlement_attempted_at']!==null && strtotime($row['settlement_attempted_at'].' UTC')<time()-79200) {
            $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='uncertain' WHERE id=?",[$id]);return null;
        }
        $gateway=new StripeCheckout($transport);
        try { $gateway->account($row['settlement_destination'],$config); }
        catch (\InvalidArgumentException $error) { $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='blocked' WHERE id=? AND settlement_key=? AND settlement_status<>'paid'",[$id,$row['settlement_key']]);return null; }
        catch (\RuntimeException $error) { return false; }
        try { $charge=self::sourceCharge($gateway->retrieve($row['payment_reference'],$config),$row); }
        catch (\InvalidArgumentException $error) { $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status=CASE WHEN settlement_status='paid' THEN 'paid' ELSE 'blocked' END,payment_status='review' WHERE id=? AND settlement_key=?",[$id,$row['settlement_key']]);return null; }
        catch (\RuntimeException $error) { return false; }
        $pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            $locked=self::lockRow($row);
            if ($locked['settlement_status']==='paid') { $pdo->commit();return true; }
            if ($locked['settlement_charge']!==null && $locked['settlement_charge']!==$charge) throw new \InvalidArgumentException('El cargo de origen cambió.');
            $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='processing',settlement_attempted_at=COALESCE(settlement_attempted_at,UTC_TIMESTAMP()),settlement_charge=? WHERE id=?",[$charge,$id]);
            $pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();$db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='blocked' WHERE id=? AND settlement_status<>'paid'",[$id]);return null; }
        // Persist the first attempt before calling the provider, then serialize it with financial notices.
        $pdo->beginTransaction();
        try {
            $locked=self::lockRow($row);
            if ($locked['settlement_status']==='paid') { $pdo->commit();return true; }
            if (strtotime($locked['settlement_attempted_at'].' UTC')<time()-79200) throw new \InvalidArgumentException('El intento requiere conciliación antes de enviarse de nuevo.');
            $transfer=$gateway->transfer($locked,$config,$charge);
            $reference=self::assertTransfer($transfer,$locked);
            $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='paid',settlement_reference=? WHERE id=?",[$reference,$id]);
            $pdo->commit();return true;
        } catch (\Throwable $error) {
            $pdo->rollBack();
            $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='uncertain' WHERE id=? AND settlement_status<>'paid'",[$id]);
            return $error instanceof \InvalidArgumentException?null:false;
        }
    }

    private static function assertTransfer(array $transfer,array $row,bool $allowReversed=false): string
    {
        if (($transfer['object']??null)!=='transfer' || !is_string($transfer['id']??null) || !preg_match('/^tr_[A-Za-z0-9_]{8,190}$/D',$transfer['id'])
            || ($transfer['amount']??null)!==(int)$row['vendor_earnings_cents'] || ($transfer['currency']??null)!=='usd'
            || ($transfer['destination']??null)!==$row['settlement_destination'] || ($transfer['source_transaction']??null)!==$row['settlement_charge']
            || ($transfer['metadata']['reservation_id']??null)!==(string)$row['id'] || ($transfer['metadata']['settlement_key']??null)!==$row['settlement_key']
            || ($transfer['livemode']??null)!==($row['payment_mode']==='live') || !is_bool($transfer['reversed']??null)
            || !is_int($transfer['amount_reversed']??null) || $transfer['amount_reversed']<0 || $transfer['amount_reversed']>(int)$row['vendor_earnings_cents']
            || (!$allowReversed && ($transfer['reversed'] || $transfer['amount_reversed']!==0))) throw new \InvalidArgumentException('La transferencia requiere conciliación.');
        return $transfer['id'];
    }

    public static function reconcile(int $id,string $reference,?StripeCheckout $gateway=null): void
    {
        $db=Database::getInstance();$row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=?',[$id]);
        if (!$row || !$row['settlement_key'] || !$row['settlement_charge']) throw new \InvalidArgumentException('No hay una transferencia incierta para consultar.');
        $transfer=($gateway??new StripeCheckout())->retrieveTransfer($reference,MarketplacePayments::configuration(true));
        $pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            $current=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$id]);
            $verified=self::assertTransfer($transfer,$current);
            if ($current['settlement_reference']!==null && $current['settlement_reference']!==$verified) throw new \InvalidArgumentException('La referencia no coincide con la liquidación registrada.');
            $db->execute("UPDATE goldensite_marketplace_reservations SET settlement_status='paid',settlement_reference=? WHERE id=?",[$verified,$id]);
            $db->execute("UPDATE goldensite_module_jobs SET state='done',finished_at=NOW(),lease_token=NULL WHERE kind='marketplace_settle' AND dedupe_key=?",[hash('sha256','marketplace_settle:'.$id)]);
            $current['settlement_status']='paid';$current['settlement_reference']=$verified;self::queueReversal($current);
            $pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }

    /** Called under the reservation lock, including when a lost transfer is reconciled later. */
    public static function queueReversal(array $row): void
    {
        $refund=(int)($row['refunded_cents']??0);$total=(int)$row['total_cents'];$net=(int)$row['vendor_earnings_cents'];
        if ($row['payment_provider']!=='stripe' || $row['settlement_status']!=='paid' || !$row['settlement_reference'] || $refund<1 || $refund>$total || $net<1) return;
        if ($total>1999999980 || $net>$total) throw new \InvalidArgumentException('Los importes requieren revisión.');
        // Cumulative proportional recovery, rounded down; the final refund recovers every remaining cent.
        $target=intdiv($net*$refund,$total);$db=Database::getInstance();$key=bin2hex(random_bytes(16));
        $db->execute('INSERT IGNORE INTO goldensite_marketplace_reversals (id,reservation_id,refund_cents,target_cents) VALUES (?,?,?,?)',[$key,$row['id'],$refund,$target]);
        $entry=$db->fetch('SELECT id FROM goldensite_marketplace_reversals WHERE reservation_id=? AND refund_cents=?',[$row['id'],$refund]);
        ModuleJobs::enqueue('marketplace','marketplace_reverse',$entry['id'],['reversal_id'=>$entry['id']],0,'marketplace-settlements');
    }

    private static function assertReversal(array $object,array $entry,array $row): string
    {
        if (($object['object']??null)!=='transfer_reversal' || !is_string($object['id']??null) || !preg_match('/^trr_[A-Za-z0-9_]{8,190}$/D',$object['id'])
            || ($object['transfer']??null)!==$row['settlement_reference'] || ($object['amount']??null)!==(int)$entry['amount_cents'] || ($object['currency']??null)!=='usd'
            || ($object['metadata']['reversal_key']??null)!==$entry['id'] || ($object['metadata']['reservation_id']??null)!==(string)$row['id']) throw new \InvalidArgumentException('La reversión no coincide con esta operación.');
        return $object['id'];
    }

    public static function reverse(array $payload,?callable $transport=null): ?bool
    {
        if (PHP_SAPI!=='cli') throw new \LogicException('La recuperación automática requiere el trabajador.');
        $key=$payload['reversal_id']??null;if (!is_string($key)||!preg_match('/^[a-f0-9]{32}$/D',$key)) return null;
        $db=Database::getInstance();$entry=$db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE id=?',[$key]);if (!$entry) return null;
        if ($entry['state']==='done') return true;
        Settings::reset();$config=MarketplacePayments::configuration(true);$row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=?',[$entry['reservation_id']]);
        if (!$row || $config['provider']!=='stripe' || !$config['automatic_settlement'] || $config['mode']!==$row['payment_mode']) return false;
        $gateway=new StripeCheckout($transport);
        try {
            $transfer=$gateway->retrieveTransfer($row['settlement_reference'],$config);self::assertTransfer($transfer,$row,true);
            if ($transfer['id']!==$row['settlement_reference']) throw new \InvalidArgumentException('Transferencia incorrecta.');
            $session=$gateway->retrieve($row['payment_reference'],$config);MarketplacePayments::assertSession($session,$row,$session['livemode']);
            $intent=$session['payment_intent']??null;$charge=is_array($intent)?($intent['latest_charge']??null):null;
            if (!is_array($charge)||($intent['id']??null)!==$row['payment_intent']||($charge['id']??null)!==$row['settlement_charge']||($charge['amount']??null)!==(int)$row['total_cents']
                || !is_int($charge['amount_refunded']??null)||$charge['amount_refunded']<(int)$entry['refund_cents']||$charge['amount_refunded']>(int)$row['total_cents']) throw new \InvalidArgumentException('El proveedor no confirma el reembolso.');
        } catch (\InvalidArgumentException $error) { $db->execute("UPDATE goldensite_marketplace_reversals SET state='blocked' WHERE id=?",[$key]);return null; }
        catch (\RuntimeException $error) { return false; }
        $pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            // Serialize every reversal for this transfer, including overlapping partial refunds.
            $locked=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$row['id']]);
            $entry=$db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE id=? FOR UPDATE',[$key]);
            if ($entry['state']==='done') { $pdo->commit();return true; }
            if ($locked['settlement_reference']!==$row['settlement_reference'] || $locked['settlement_status']!=='paid' || (int)$locked['refunded_cents']<(int)$entry['refund_cents']) throw new \InvalidArgumentException('La recuperación requiere revisión.');
            $other=$db->fetch("SELECT id FROM goldensite_marketplace_reversals WHERE reservation_id=? AND id<>? AND attempted_at IS NOT NULL AND state<>'done' LIMIT 1",[$row['id'],$key]);
            if ($other) { $pdo->commit();return false; }
            $done=(int)$db->fetch("SELECT COALESCE(SUM(amount_cents),0) n FROM goldensite_marketplace_reversals WHERE reservation_id=? AND state='done'",[$row['id']])['n'];
            if ($entry['attempted_at']!==null && strtotime($entry['attempted_at'].' UTC')<time()-79200) throw new \InvalidArgumentException('Consulta la reversión antigua antes de reintentar.');
            if ($entry['amount_cents']===null) {
                if ($transfer['amount_reversed']!==$done) throw new \InvalidArgumentException('Hay reversiones externas pendientes de conciliar.');
                $amount=max(0,(int)$entry['target_cents']-$done);
                $db->execute("UPDATE goldensite_marketplace_reversals SET amount_cents=?,state=IF(?=0,'done','processing'),attempted_at=IF(?=0,NULL,UTC_TIMESTAMP()) WHERE id=?",[$amount,$amount,$amount,$key]);
                $entry['amount_cents']=$amount;$entry['attempted_at']=gmdate('Y-m-d H:i:s');
            }
            $pdo->commit();
            if ((int)$entry['amount_cents']===0) return true;
            // Persist the exact parameters before making the idempotent provider request.
            $pdo->beginTransaction();$db->fetch('SELECT id FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$row['id']]);
            $fresh=$db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE id=? FOR UPDATE',[$key]);
            if ($fresh['state']==='done') { $pdo->commit();return true; }
            if (strtotime($fresh['attempted_at'].' UTC')<time()-79200) throw new \InvalidArgumentException('Consulta la reversión antigua antes de reintentar.');
            $object=$gateway->reverseTransfer($row,$fresh,$config);$reference=self::assertReversal($object,$fresh,$row);
            $db->execute("UPDATE goldensite_marketplace_reversals SET state='done',reference=? WHERE id=?",[$reference,$key]);$pdo->commit();return true;
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $db->execute("UPDATE goldensite_marketplace_reversals SET state=? WHERE id=? AND state<>'done'",[$error instanceof \InvalidArgumentException?'blocked':'uncertain',$key]);
            return $error instanceof \InvalidArgumentException?null:false;
        }
    }

    public static function reconcileReversal(string $key,string $reference,?StripeCheckout $gateway=null): void
    {
        $db=Database::getInstance();$entry=$db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE id=?',[$key]);
        if (!$entry || $entry['attempted_at']===null || (int)$entry['amount_cents']<1) throw new \InvalidArgumentException('No hay un intento de reversión para consultar.');
        $row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=?',[$entry['reservation_id']]);$config=MarketplacePayments::configuration(true);
        if ($config['mode']!==$row['payment_mode'] || $config['provider']!=='stripe') throw new \InvalidArgumentException('El entorno no coincide.');
        $gateway??=new StripeCheckout();$transfer=$gateway->retrieveTransfer($row['settlement_reference'],$config);self::assertTransfer($transfer,$row,true);
        if ($transfer['id']!==$row['settlement_reference']) throw new \InvalidArgumentException('Transferencia incorrecta.');
        $object=$gateway->retrieveReversal($row['settlement_reference'],$reference,$config);$verified=self::assertReversal($object,$entry,$row);
        $pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            $db->fetch('SELECT id FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$row['id']]);$current=$db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE id=? FOR UPDATE',[$key]);
            if ($current['reference']!==null && $current['reference']!==$verified) throw new \InvalidArgumentException('La referencia no coincide.');
            $db->execute("UPDATE goldensite_marketplace_reversals SET state='done',reference=? WHERE id=?",[$verified,$key]);
            $db->execute("UPDATE goldensite_module_jobs SET state='done',finished_at=NOW(),lease_token=NULL WHERE kind='marketplace_reverse' AND dedupe_key=?",[hash('sha256','marketplace_reverse:'.$key)]);$pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }

    public static function retryReversal(string $key): void
    {
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            $entry=$db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE id=? FOR UPDATE',[$key]);
            if (!$entry || $entry['state']==='done' || ($entry['attempted_at']!==null && strtotime($entry['attempted_at'].' UTC')<time()-79200)) throw new \InvalidArgumentException('Consulta el intento anterior antes de reintentar.');
            $job=ModuleJobs::enqueue('marketplace','marketplace_reverse',$key,['reversal_id'=>$key],0,'marketplace-settlements');
            $db->execute("UPDATE goldensite_module_jobs SET state='queued',run_at=UNIX_TIMESTAMP(),attempts=0,lease_token=NULL,finished_at=NULL WHERE id=? AND state IN ('failed','cancelled','uncertain')",[$job]);
            if ((int)$pdo->query('SELECT ROW_COUNT()')->fetchColumn()!==1) throw new \InvalidArgumentException('La tarea ya está pendiente o en ejecución.');
            $db->execute("UPDATE goldensite_marketplace_reversals SET state='queued' WHERE id=?",[$key]);$pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }
}
