<?php
declare(strict_types=1);
namespace App\Core;

/** Commercial purchase documents. Local fiscal certification belongs to the merchant. */
final class MarketplaceInvoices
{
    public static function configuration(): array
    {
        return ['enabled'=>Settings::get('marketplace_invoice_enabled','0')==='1','country'=>Settings::get('marketplace_tax_country',''),
            'mode'=>Settings::get('marketplace_tax_mode','included'),'rate'=>Settings::get('marketplace_tax_rate','0.00'),
            'issuer'=>Settings::get('marketplace_invoice_issuer',''),'document'=>Settings::get('marketplace_invoice_document',''),
            'address'=>Settings::get('marketplace_invoice_address','')];
    }

    private static function text(array $fields,string $key,int $max,bool $required=true): string
    {
        $value=$fields[$key]??'';
        if (!is_string($value)||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$max||preg_match('/[\x00-\x1f\x7f]/',$value)||($required&&trim($value)==='')) throw new \InvalidArgumentException('Revisa los datos de facturación: '.$key.'.');
        return trim($value);
    }

    public static function save(array $fields): void
    {
        $enabled=($fields['invoice_enabled']??'0')==='1';$country=self::text($fields,'tax_country',2,$enabled);
        if ($country!==''&&!preg_match('/^[A-Z]{2}$/D',$country)) throw new \InvalidArgumentException('Usa el código de país de dos letras mayúsculas.');
        $mode=$fields['tax_mode']??'included';if (!in_array($mode,['included','added'],true)) throw new \InvalidArgumentException('Selecciona cómo se aplica el IVA.');
        MarketplaceCommission::rate($fields['tax_rate']??'0.00');
        $values=['marketplace_invoice_enabled'=>$enabled?'1':'0','marketplace_tax_country'=>$country,'marketplace_tax_mode'=>$mode,'marketplace_tax_rate'=>$fields['tax_rate']??'0.00',
            'marketplace_invoice_issuer'=>self::text($fields,'invoice_issuer',150,$enabled),'marketplace_invoice_document'=>self::text($fields,'invoice_document',80,$enabled),
            'marketplace_invoice_address'=>self::text($fields,'invoice_address',255,$enabled)];
        $pdo=Database::getInstance()->getConnection();$pdo->beginTransaction();
        try { MarketplacePayments::lockConfiguration();foreach ($values as $key=>$value) Settings::set($key,$value);$pdo->commit(); }
        catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }

    public static function quote(int $price,int $quantity,bool $exempt,int $shipping,array $policy): array
    {
        if ($price<1||$price>99999999||$quantity<1||$quantity>20||$shipping<0||$shipping>99999999) throw new \InvalidArgumentException('Importes de compra no válidos.');
        $gross=$price*$quantity;$rate=$exempt?0:MarketplaceCommission::rate($policy['rate']);
        if ($policy['mode']==='included') { $base=intdiv($gross*10000+intdiv(10000+$rate,2),10000+$rate);$tax=$gross-$base; }
        elseif ($policy['mode']==='added') { $base=$gross;$tax=intdiv($base*$rate+5000,10000); }
        else throw new \InvalidArgumentException('Configuración de IVA inválida.');
        $total=$base+$tax+$shipping;if ($total>1999999980) throw new \InvalidArgumentException('La compra supera el importe permitido.');
        return ['subtotal_cents'=>$base,'tax_cents'=>$tax,'shipping_cents'=>$shipping,'total_cents'=>$total,'tax_bps'=>$rate,'tax_exempt'=>$exempt];
    }

    public static function snapshot(array $item,int $quantity,array $billing): ?array
    {
        $policy=self::configuration();if (!$policy['enabled']) return null;
        $customer=['name'=>self::text($billing,'billing_name',150),'document'=>self::text($billing,'billing_document',80),
            'address'=>self::text($billing,'billing_address',255,(int)$item['shipping_cents']>0)];
        $totals=self::quote(Money::cents((string)$item['price']),$quantity,(bool)$item['tax_exempt'],(int)$item['shipping_cents'],$policy);
        return ['customer'=>$customer,'issuer'=>['name'=>$policy['issuer'],'document'=>$policy['document'],'address'=>$policy['address'],'country'=>$policy['country']],
            'item'=>['title'=>$item['title'],'quantity'=>$quantity,'unit_price_cents'=>Money::cents((string)$item['price']),'vendor'=>$item['store_name']],
            'currency'=>'USD','tax_mode'=>$policy['mode'],'totals'=>$totals];
    }

    /** The payment transaction and reservation lock prevent duplicated or mutable documents. */
    public static function issue(int $reservation): void
    {
        $db=Database::getInstance();$row=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=? FOR UPDATE',[$reservation]);
        if (!$row || $row['payment_status']!=='paid' || $row['billing_snapshot']===null) return;
        $snapshot=json_decode($row['billing_snapshot'],true,32,JSON_THROW_ON_ERROR);
        if (($snapshot['totals']['total_cents']??null)!==(int)$row['total_cents']) throw new \InvalidArgumentException('El desglose de la factura no coincide con el cobro.');
        $number='GS-'.gmdate('Y').'-'.str_pad((string)$reservation,10,'0',STR_PAD_LEFT);
        $snapshot['payment_mode']=$row['payment_mode'];$snapshot['payment_reference']=$row['payment_reference'];
        $customer=$db->fetch('SELECT email FROM users WHERE id=?',[$row['buyer_id']]);$snapshot['customer']['email']=$customer['email']??'';
        $db->execute('INSERT IGNORE INTO goldensite_marketplace_invoices (reservation_id,number,snapshot) VALUES (?,?,?)',[$reservation,$number,json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        ModuleJobs::enqueue('marketplace','marketplace_invoice',(string)$reservation,['reservation_id'=>$reservation],0,'marketplace-invoices');
    }

    public static function pdf(array $invoice): string
    {
        $data=json_decode($invoice['snapshot'],true,32,JSON_THROW_ON_ERROR);$e=ConsoleView::escape(...);$money=Money::display(...);
        ob_start();require dirname(__DIR__,2).'/views/marketplace/invoice.php';$html=ob_get_clean();
        $options=new \Dompdf\Options();$options->set('isRemoteEnabled',false);$options->set('isPhpEnabled',false);$options->set('isJavascriptEnabled',false);
        $options->set('defaultFont','DejaVu Sans');$options->setChroot(dirname(__DIR__,2).'/vendor/dompdf/dompdf');
        $private=dirname(__DIR__,2).'/storage/cache/invoice-pdf';if (!is_dir($private)&&!mkdir($private,0700,true)&&!is_dir($private)) throw new \RuntimeException('No se pudo preparar la factura.');
        $options->set('tempDir',$private);$options->set('fontCache',$private);
        $pdf=new \Dompdf\Dompdf($options);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4');$pdf->render();return $pdf->output();
    }

    public static function deliver(array $payload,?callable $transport=null): ?bool
    {
        if (PHP_SAPI!=='cli') throw new \LogicException('El correo de facturas requiere el trabajador.');
        $id=filter_var($payload['reservation_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if (!$id) return null;
        $db=Database::getInstance();$invoice=$db->fetch('SELECT * FROM goldensite_marketplace_invoices WHERE reservation_id=?',[$id]);if (!$invoice) return null;
        if ($invoice['mail_state']==='sent') return true;
        if ($invoice['mail_state']!=='queued') return null;
        $data=json_decode($invoice['snapshot'],true,32,JSON_THROW_ON_ERROR);$pdf=self::pdf($invoice);
        $db->execute("UPDATE goldensite_marketplace_invoices SET mail_state='sending' WHERE reservation_id=? AND mail_state='queued'",[$id]);
        if ((int)$db->getConnection()->query('SELECT ROW_COUNT()')->fetchColumn()!==1) return null;
        try {
            $attachments=[['name'=>$invoice['number'].'.pdf','content'=>$pdf,'mime'=>'application/pdf']];
            $body='Adjuntamos tu factura '.$invoice['number'].'. También está disponible en tu historial de compras del Marketplace.';
            $ok=$transport!==null?$transport($data['customer']['email'],'Factura '.$invoice['number'],$body,$attachments):MailTransport::send($data['customer']['email'],'Factura '.$invoice['number'],$body,$attachments);
            $db->execute('UPDATE goldensite_marketplace_invoices SET mail_state=? WHERE reservation_id=?',[$ok===true?'sent':'uncertain',$id]);return $ok===true?true:null;
        } catch (\Throwable $error) { $db->execute("UPDATE goldensite_marketplace_invoices SET mail_state='uncertain' WHERE reservation_id=?",[$id]);return null; }
    }

    public static function retryMail(int $id): void
    {
        $db=Database::getInstance();$pdo=$db->getConnection();$pdo->beginTransaction();
        try {
            $invoice=$db->fetch('SELECT mail_state FROM goldensite_marketplace_invoices WHERE reservation_id=? FOR UPDATE',[$id]);
            $job=$db->fetch('SELECT id,state FROM goldensite_module_jobs WHERE dedupe_key=? FOR UPDATE',[hash('sha256','marketplace_invoice:'.$id)]);
            if (!$invoice || !$job || !in_array($invoice['mail_state'],['uncertain','sending'],true) || !in_array($job['state'],['cancelled','failed','uncertain'],true)) throw new \InvalidArgumentException('La factura ya fue enviada o la tarea sigue pendiente.');
            $db->execute("UPDATE goldensite_marketplace_invoices SET mail_state='queued' WHERE reservation_id=?",[$id]);
            $db->execute("UPDATE goldensite_module_jobs SET state='queued',run_at=UNIX_TIMESTAMP(),attempts=0,lease_token=NULL,finished_at=NULL WHERE id=?",[$job['id']]);$pdo->commit();
        } catch (\Throwable $error) { $pdo->rollBack();throw $error; }
    }
}
