<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404);exit; }
$fixture=$argv[1]??'';
if (!is_dir($fixture) || !is_file($fixture.'/.env')) throw new RuntimeException('Isolated fixture required');
require $fixture.'/vendor/autoload.php';
use App\Core\{Database,Environment,Settings,MarketplaceReservations,MarketplacePayments,MarketplaceSettlements,ModuleJobs,StripeCheckout};
Environment::load($fixture.'/.env');
$expectedDatabase=getenv('GOLDENSITE_TEST_DB');
if (Environment::get('DB_HOST')!=='127.0.0.1' || !is_string($expectedDatabase)
    || !preg_match('/^goldensite_test_[a-z0-9_]+$/D',$expectedDatabase)
    || !hash_equals($expectedDatabase,Environment::get('DB_NAME'))
    || !filter_var(Environment::get('DB_PORT'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1024,'max_range'=>65535]])) throw new RuntimeException('Only the isolated installer test database is permitted');
$db=Database::getInstance();$pdo=$db->getConnection();$checks=0;
$check=static function(bool $ok,string $label)use(&$checks){$checks++;if(!$ok)throw new RuntimeException($label);};
$buyer=(int)$db->fetch("SELECT id FROM users WHERE email='owner@example.test'")['id'];
$other=(int)$db->fetch("SELECT id FROM users WHERE email='other@marketplace.example.test'")['id'];
$db->execute("INSERT INTO goldensite_vendors (user_id,store_name,slug,status) VALUES (?,'Liquidación de prueba','settlement-fixture','active')",[$other]);$vendor=(int)$db->lastInsertId();
$db->execute("INSERT INTO goldensite_marketplace_products (vendor_id,title,slug,price,stock,status) VALUES (?,'Producto liquidable','settlement-product',100.00,50,'published')",[$vendor]);$product=(int)$db->lastInsertId();
$db->execute("INSERT INTO goldensite_vendor_payout_accounts (vendor_id,payout_method,account_details,balance_available) VALUES (?,'legacy-bank','legacy-fixture',3.21)",[$vendor]);$legacy=(int)$db->lastInsertId();
$account='acct_SettlementFixture1234';$accountEnabled=true;$sessions=[];$ledger=[];$posts=0;$lostOnce=false;$posted=[];$reentrant=null;$reversalLedger=[];$reversalPosts=0;$lostReversal=false;$denyReversal=false;
$transport=static function($url,$fields,$headers,$method='POST')use(&$accountEnabled,$account,&$sessions,&$ledger,&$posts,&$lostOnce,&$posted,&$reentrant,&$reversalLedger,&$reversalPosts,&$lostReversal,&$denyReversal){
 $path=parse_url($url,PHP_URL_PATH);
 if(str_starts_with($path,'/v1/accounts/'))return ['status'=>200,'body'=>json_encode(['object'=>'account','id'=>$account,'details_submitted'=>true,'payouts_enabled'=>$accountEnabled,'capabilities'=>['transfers'=>$accountEnabled?'active':'inactive']])];
 if(str_starts_with($path,'/v1/checkout/sessions/')){$id=basename($path);return ['status'=>isset($sessions[$id])?200:404,'body'=>json_encode($sessions[$id]??[])];}
 if($path==='/v1/transfers' && $method==='POST'){
  $posts++;$key='';foreach($headers as $header)if(str_starts_with($header,'Idempotency-Key: '))$key=substr($header,17);
  $posted[]=[$key,$fields];if($key==='')throw new RuntimeException('Missing idempotency key');
  if(!isset($ledger[$key]))$ledger[$key]=['id'=>'tr_FixtureTransfer'.(count($ledger)+1),'object'=>'transfer','amount'=>$fields['amount'],'currency'=>'usd','destination'=>$fields['destination'],'source_transaction'=>$fields['source_transaction'],'metadata'=>$fields['metadata'],'livemode'=>false,'reversed'=>false,'amount_reversed'=>0];
  if($reentrant!==null){$call=$reentrant;$reentrant=null;$call();}
  if($lostOnce){$lostOnce=false;return ['status'=>0,'body'=>''];}
  return ['status'=>200,'body'=>json_encode($ledger[$key])];
 }
 if(preg_match('~^/v1/transfers/(tr_[^/]+)/reversals(?:/(trr_[^/]+))?$~',$path,$m)){
  if($method==='GET'){foreach($reversalLedger as $r)if($r['id']===($m[2]??''))return ['status'=>200,'body'=>json_encode($r)];return ['status'=>404,'body'=>'{}'];}
  $reversalPosts++;if($denyReversal)return ['status'=>400,'body'=>'{}'];$key='';foreach($headers as $header)if(str_starts_with($header,'Idempotency-Key: '))$key=substr($header,17);if($key==='')throw new RuntimeException('Missing reversal idempotency');
  if(!isset($reversalLedger[$key])){
   $reversalLedger[$key]=['id'=>'trr_FixtureReversal'.(count($reversalLedger)+1),'object'=>'transfer_reversal','transfer'=>$m[1],'amount'=>$fields['amount'],'currency'=>'usd','metadata'=>$fields['metadata']];
   foreach($ledger as &$t)if($t['id']===$m[1]){$t['amount_reversed']+=$fields['amount'];$t['reversed']=$t['amount_reversed']===$t['amount'];}unset($t);
  }
  if($lostReversal){$lostReversal=false;return ['status'=>0,'body'=>''];}return ['status'=>200,'body'=>json_encode($reversalLedger[$key])];
 }
 if(str_starts_with($path,'/v1/transfers/')){foreach($ledger as $transfer)if($transfer['id']===basename($path))return ['status'=>200,'body'=>json_encode($transfer)];return ['status'=>404,'body'=>'{}'];}
 throw new RuntimeException('Unexpected provider request');
};
$gateway=new StripeCheckout($transport);
$accountEnabled=false;$denied=false;try{MarketplaceSettlements::saveAccount($vendor,$account,$gateway);}catch(InvalidArgumentException){$denied=true;}
$check($denied,'Rejects unverified connected account');
$accountEnabled=true;MarketplaceSettlements::saveAccount($vendor,$account,$gateway);MarketplaceSettlements::saveAccount($vendor,$account,$gateway);
$check((int)$db->fetch("SELECT COUNT(*) n FROM goldensite_vendor_payout_accounts WHERE vendor_id=? AND payout_method='stripe_test'",[$vendor])['n']===1,'Reuses one payout account per vendor and environment');
$check($db->fetch('SELECT balance_available,account_details FROM goldensite_vendor_payout_accounts WHERE id=?',[$legacy])===['balance_available'=>'3.21','account_details'=>'legacy-fixture'],'Preserves legacy balance and account data');
Settings::set('marketplace_auto_settlement','1');Settings::set('marketplace_commission_percent','12.50');
$row=static fn(int $id)=>$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=?',[$id]);
$job=static fn(int $id)=>$db->fetch("SELECT id FROM goldensite_module_jobs WHERE kind='marketplace_settle' AND dedupe_key=?",[hash('sha256','marketplace_settle:'.$id)])['id']??null;
$make=static function()use($db,$buyer,$product,&$sessions,$gateway){
 $id=MarketplaceReservations::reserve($buyer,$product,1,bin2hex(random_bytes(16)));
 $db->execute("UPDATE goldensite_marketplace_reservations SET payment_status='paid',payment_provider='stripe',payment_mode='test',payment_token=?,payment_reference=?,payment_intent=?,commission_bps=1250,platform_commission_cents=1250,vendor_earnings_cents=8750 WHERE id=?",[bin2hex(random_bytes(16)),'cs_test_SettleFixture'.$id,'pi_SettleFixture'.$id,$id]);
 $r=$db->fetch('SELECT * FROM goldensite_marketplace_reservations WHERE id=?',[$id]);
 $sessions[$r['payment_reference']]=['id'=>$r['payment_reference'],'object'=>'checkout.session','status'=>'complete','payment_status'=>'paid','client_reference_id'=>(string)$id,'metadata'=>['reservation_id'=>(string)$id,'payment_token'=>$r['payment_token']],'amount_total'=>10000,'currency'=>'usd','livemode'=>false,'url'=>null,'payment_intent'=>['id'=>$r['payment_intent'],'latest_charge'=>['id'=>'ch_SettleFixture'.$id,'amount'=>10000,'amount_refunded'=>0,'paid'=>true,'captured'=>true,'disputed'=>false]]];
 MarketplaceReservations::resolve($id,'fulfilled');return $id;
};
$first=$make();$check($job($first)===null,'No settlement before delivery confirmation');
MarketplacePayments::confirmDelivery($first,$other);$check($job($first)===null,'Another buyer cannot release funds');
MarketplacePayments::confirmDelivery($first,$buyer);$firstJob=$job($first);
$check(is_string($firstJob)&&$row($first)['settlement_status']==='queued'&&$posts===0,'Buyer confirmation atomically queues without sending money in request');
MarketplacePayments::confirmDelivery($first,$buyer);$check($job($first)===$firstJob&&ModuleJobs::counts('marketplace-settlements')['queued']===1,'Repeated confirmation creates one job');
Settings::set('marketplace_commission_percent','50.00');
$claimResult='';$reentrant=static function()use($firstJob,$transport,&$claimResult){$claimResult=ModuleJobs::run($firstJob,$transport);};
$check(ModuleJobs::run($firstJob,$transport)==='done','Existing module worker completes settlement');
$check($claimResult==='processing','Concurrent execution cannot claim an already running job');
$check($row($first)['settlement_status']==='paid'&&$posted[0][1]['amount']===8750,'Pays snapshot net after commission without recalculation');
$check($posted[0][1]['destination']===$account&&$posted[0][1]['source_transaction']==='ch_SettleFixture'.$first,'Locks recipient and original charge');
$before=$posts;$check(ModuleJobs::run($firstJob,$transport)==='done'&&$posts===$before,'Completed job cannot transfer again');
$second=$make();MarketplacePayments::confirmDelivery($second,$buyer);
$accountChange=false;try{MarketplaceSettlements::saveAccount($vendor,$account,$gateway);}catch(InvalidArgumentException){$accountChange=true;}$check($accountChange,'Cannot replace recipient while a settlement is open');
$lostOnce=true;$secondJob=$job($second);$check(ModuleJobs::run($secondJob,$transport)==='retry'&&$row($second)['settlement_status']==='uncertain','Lost provider response retains uncertain transfer');
$providerCount=count($ledger);$pdo->exec("UPDATE goldensite_module_jobs SET run_at=0 WHERE id=".$pdo->quote($secondJob));
$check(ModuleJobs::run($secondJob,$transport)==='done'&&count($ledger)===$providerCount,'Retry reuses provider idempotency key without duplicate transfer');
$check($posted[count($posted)-1]===$posted[count($posted)-2],'Retry preserves identical destination and amount');
$refund=$make();MarketplacePayments::confirmDelivery($refund,$buyer);$sessions[$row($refund)['payment_reference']]['payment_intent']['latest_charge']['amount_refunded']=100;
$before=$posts;$check(ModuleJobs::run($job($refund),$transport)==='cancelled'&&$posts===$before&&$row($refund)['payment_status']==='review','Refund before worker prevents transfer');
$timeout=$make();MarketplacePayments::confirmDelivery($timeout,$buyer);$lostOnce=true;ModuleJobs::run($job($timeout),$transport);
$uncertain=$row($timeout);$stored=$ledger['marketplace-settlement-'.$uncertain['settlement_key']];
$pdo->exec("UPDATE goldensite_marketplace_reservations SET settlement_attempted_at=UTC_TIMESTAMP()-INTERVAL 23 HOUR WHERE id=".$timeout);
$pdo->exec("UPDATE goldensite_module_jobs SET run_at=0 WHERE id=".$pdo->quote($job($timeout)));$before=$posts;
$check(ModuleJobs::run($job($timeout),$transport)==='cancelled'&&$posts===$before,'Old uncertain attempt is not resent after idempotency safety period');
$wrong=false;try{MarketplaceSettlements::reconcile($timeout,$row($first)['settlement_reference'],$gateway);}catch(InvalidArgumentException){$wrong=true;}$check($wrong&&$row($timeout)['settlement_status']==='uncertain','Transfer from another order cannot settle selected order');
MarketplaceSettlements::reconcile($timeout,$stored['id'],$gateway);$check($row($timeout)['settlement_status']==='paid'&&$posts===$before,'Read-only reconciliation confirms existing transfer without another payment');
$check($db->fetch('SELECT state FROM goldensite_module_jobs WHERE id=?',[$job($timeout)])['state']==='done','Reconciliation closes uncertain queue evidence atomically');
$manualBlocked=false;try{MarketplacePayments::recordManual($second,'record_settlement','duplicate-manual');}catch(InvalidArgumentException){$manualBlocked=true;}$check($manualBlocked,'Manual path cannot duplicate automatic settlement');
$suspended=$make();MarketplacePayments::confirmDelivery($suspended,$buyer);$db->execute("UPDATE goldensite_vendors SET status='suspended' WHERE id=?",[$vendor]);$before=$posts;
$check(ModuleJobs::run($job($suspended),$transport)==='cancelled'&&$posts===$before,'Suspended seller receives no automatic transfer');$db->execute("UPDATE goldensite_vendors SET status='active' WHERE id=?",[$vendor]);
$db->execute("UPDATE goldensite_vendor_payout_accounts SET payout_method='fixture-paused' WHERE vendor_id=? AND payout_method='stripe_test'",[$vendor]);
$missing=$make();MarketplacePayments::confirmDelivery($missing,$buyer);$check($row($missing)['settlement_status']==='blocked'&&$job($missing)===null,'Missing account blocks transfer without discarding buyer confirmation');
$db->execute("UPDATE goldensite_vendor_payout_accounts SET payout_method='stripe_test' WHERE vendor_id=? AND payout_method='fixture-paused'",[$vendor]);
MarketplaceSettlements::resume($missing);$check($row($missing)['settlement_status']==='queued'&&is_string($job($missing)),'Can queue after correcting missing account');
$zero=$make();$db->execute('UPDATE goldensite_marketplace_reservations SET commission_bps=10000,platform_commission_cents=10000,vendor_earnings_cents=0 WHERE id=?',[$zero]);$before=$posts;
MarketplacePayments::confirmDelivery($zero,$buyer);$check($row($zero)['settlement_status']==='not_due'&&$job($zero)===null&&$posts===$before,'Zero net does not create a zero or invented transfer');
$unstarted=$make();MarketplacePayments::confirmDelivery($unstarted,$buyer);$unstartedKey=$row($unstarted)['settlement_key'];$unstartedJob=$job($unstarted);
$db->execute("UPDATE goldensite_module_jobs SET state='uncertain' WHERE id=?",[$unstartedJob]);
MarketplaceSettlements::resume($unstarted);$check($job($unstarted)===$unstartedJob&&$row($unstarted)['settlement_key']===$unstartedKey,'Interrupted unstarted job resumes with same identity');
Settings::set('marketplace_auto_settlement','0');$before=$posts;$check(ModuleJobs::run($job($missing),$transport)==='paused'&&$posts===$before,'Disabled automation pauses existing job without spending attempts');
$check($db->fetch('SELECT balance_available,account_details FROM goldensite_vendor_payout_accounts WHERE id=?',[$legacy])===['balance_available'=>'3.21','account_details'=>'legacy-fixture'],'Never invents or rewrites legacy wallet balances');
Settings::set('marketplace_auto_settlement','1');
$refundEvent=static function(int $id,int $amount)use($row,&$sessions,$db){
 $r=$row($id);$sessions[$r['payment_reference']]['payment_intent']['latest_charge']['amount_refunded']=$amount;
 $body=json_encode(['type'=>'charge.refunded','livemode'=>false,'data'=>['object'=>['payment_intent'=>$r['payment_intent'],'amount_refunded'=>$amount]]]);$time=(string)time();$secret=MarketplacePayments::configuration(true)['webhook'];
 MarketplacePayments::receive($body,'t='.$time.',v1='.hash_hmac('sha256',$time.'.'.$body,$secret));
 return $db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE reservation_id=? AND refund_cents=?',[$id,$amount]);
};
$reverseJob=static fn(string $key)=>$db->fetch("SELECT id FROM goldensite_module_jobs WHERE dedupe_key=?",[hash('sha256','marketplace_reverse:'.$key)])['id'];
$recover=$make();MarketplacePayments::confirmDelivery($recover,$buyer);ModuleJobs::run($job($recover),$transport);
$partial=$refundEvent($recover,2500);$refundEvent($recover,2500);$check((int)$db->fetch('SELECT COUNT(*) n FROM goldensite_marketplace_reversals WHERE reservation_id=?',[$recover])['n']===1,'Repeated refund queues one recovery');
$lostReversal=true;$recoverJob=$reverseJob($partial['id']);
$check(ModuleJobs::run($recoverJob,$transport)==='retry','Lost reversal response retains retry');$providerReversals=count($reversalLedger);
$db->execute('UPDATE goldensite_module_jobs SET run_at=0 WHERE id=?',[$recoverJob]);
$check(ModuleJobs::run($recoverJob,$transport)==='done'&&count($reversalLedger)===$providerReversals,'Reversal retry reuses original operation');
$confirmed=$db->fetch('SELECT * FROM goldensite_marketplace_reversals WHERE id=?',[$partial['id']]);
$check((int)$confirmed['amount_cents']===2187&&$row($recover)['payment_status']==='review','Partial recovery uses original seller net and preserves review');
$full=$refundEvent($recover,10000);$check(ModuleJobs::run($reverseJob($full['id']),$transport)==='done','Full refund recovers remainder');
$sum=(int)$db->fetch("SELECT SUM(amount_cents) n FROM goldensite_marketplace_reversals WHERE reservation_id=? AND state='done'",[$recover])['n'];$check($sum===8750,'Partial and full recovery never exceed net paid');
$beforeReversals=$reversalPosts;$refundEvent($recover,2500);$refundEvent($recover,10000);ModuleJobs::run($reverseJob($full['id']),$transport);
$check($reversalPosts===$beforeReversals,'Repeated and out-of-order refunds never debit seller again');
$old=$make();MarketplacePayments::confirmDelivery($old,$buyer);ModuleJobs::run($job($old),$transport);$oldEntry=$refundEvent($old,10000);$oldJob=$reverseJob($oldEntry['id']);$lostReversal=true;ModuleJobs::run($oldJob,$transport);
$object=$reversalLedger['marketplace-reversal-'.$oldEntry['id']];$db->execute('UPDATE goldensite_marketplace_reversals SET attempted_at=UTC_TIMESTAMP()-INTERVAL 23 HOUR WHERE id=?',[$oldEntry['id']]);$db->execute('UPDATE goldensite_module_jobs SET run_at=0 WHERE id=?',[$oldJob]);$beforeReversals=$reversalPosts;
$check(ModuleJobs::run($oldJob,$transport)==='cancelled'&&$reversalPosts===$beforeReversals,'Old reversal is not resent outside safe idempotency window');
$bad=false;try{MarketplaceSettlements::reconcileReversal($oldEntry['id'],$confirmed['reference'],$gateway);}catch(InvalidArgumentException){$bad=true;}$check($bad,'Rejects reversal belonging to different transfer');
MarketplaceSettlements::reconcileReversal($oldEntry['id'],$object['id'],$gateway);MarketplaceSettlements::reconcileReversal($oldEntry['id'],$object['id'],$gateway);
$check(ModuleJobs::run($oldJob,$transport)==='done'&&$reversalPosts===$beforeReversals,'Reconciliation closes reversal without new debit');
$insufficient=$make();MarketplacePayments::confirmDelivery($insufficient,$buyer);ModuleJobs::run($job($insufficient),$transport);$noFunds=$refundEvent($insufficient,10000);$noFundsJob=$reverseJob($noFunds['id']);$denyReversal=true;
for($attempt=0;$attempt<5;$attempt++){$db->execute('UPDATE goldensite_module_jobs SET run_at=0 WHERE id=?',[$noFundsJob]);ModuleJobs::run($noFundsJob,$transport);}
$check($db->fetch('SELECT state FROM goldensite_module_jobs WHERE id=?',[$noFundsJob])['state']==='failed'&&$db->fetch('SELECT reference FROM goldensite_marketplace_reversals WHERE id=?',[$noFunds['id']])['reference']===null,'Provider refusal never records invented recovery');
$denyReversal=false;MarketplaceSettlements::retryReversal($noFunds['id']);$check(ModuleJobs::run($noFundsJob,$transport)==='done','Admin retry uses the same operation after provider recovery');
$policy=['invoice_enabled'=>'1','tax_country'=>'UY','tax_mode'=>'added','tax_rate'=>'22.00','invoice_issuer'=>'Comercio de prueba','invoice_document'=>'DEMO-NO-FISCAL','invoice_address'=>'Dirección de prueba'];
App\Core\MarketplaceInvoices::save($policy);$invoicePolicy=App\Core\MarketplaceInvoices::configuration();
$quote=App\Core\MarketplaceInvoices::quote(10000,2,false,500,$invoicePolicy);$check($quote['subtotal_cents']===20000&&$quote['tax_cents']===4400&&$quote['total_cents']===24900,'VAT added plus one delivery fee conserves total');
$invoicePolicy['mode']='included';$quote=App\Core\MarketplaceInvoices::quote(12200,1,false,500,$invoicePolicy);$check($quote['subtotal_cents']===10000&&$quote['tax_cents']===2200&&$quote['total_cents']===12700,'VAT included is split without double taxation');
$quote=App\Core\MarketplaceInvoices::quote(10000,1,true,500,$invoicePolicy);$check($quote['tax_cents']===0&&$quote['total_cents']===10500,'Exempt article has no VAT');
$invalidBilling=false;try{MarketplaceReservations::reserve($buyer,$product,1,bin2hex(random_bytes(16)));}catch(InvalidArgumentException){$invalidBilling=true;}$check($invalidBilling,'Enabled billing requires customer identity');
$db->execute('UPDATE goldensite_marketplace_products SET shipping_cents=500,tax_exempt=0 WHERE id=?',[$product]);
$billing=['billing_name'=>'Cliente Álvaro de prueba','billing_document'=>'DOC-DEMO-123','billing_address'=>'Calle de prueba'];$invoiceId=MarketplaceReservations::reserve($buyer,$product,1,bin2hex(random_bytes(16)),$billing);
$check((int)$row($invoiceId)['total_cents']===12700,'Reservation stores server-calculated VAT and shipping');
$db->execute("UPDATE goldensite_marketplace_reservations SET payment_provider='bank_transfer',payment_mode='test',payment_status='pending' WHERE id=?",[$invoiceId]);
MarketplacePayments::recordManual($invoiceId,'confirm_bank','INVOICE-TEST-PAID');
MarketplaceReservations::resolve($invoiceId,'fulfilled');
$invoice=$db->fetch('SELECT * FROM goldensite_marketplace_invoices WHERE reservation_id=?',[$invoiceId]);$snapshot=json_decode($invoice['snapshot'],true);
$check($snapshot['customer']['name']===$billing['billing_name']&&$snapshot['customer']['document']===$billing['billing_document'],'Invoice preserves customer identity and issuer snapshot');
$pdo->beginTransaction();App\Core\MarketplaceInvoices::issue($invoiceId);$pdo->commit();
$check((int)$db->fetch('SELECT COUNT(*) n FROM goldensite_marketplace_invoices WHERE reservation_id=?',[$invoiceId])['n']===1,'Repeated payment issuance cannot duplicate invoice');
$policy['tax_rate']='5.00';App\Core\MarketplaceInvoices::save($policy);$check($db->fetch('SELECT snapshot FROM goldensite_marketplace_invoices WHERE reservation_id=?',[$invoiceId])['snapshot']===$invoice['snapshot'],'Later tax changes do not rewrite issued invoice');
$pdf=App\Core\MarketplaceInvoices::pdf($invoice);$check(str_starts_with($pdf,'%PDF-')&&str_contains($pdf,'%%EOF'),'Real PDF is generated from escaped immutable data');
$invoiceJob=$db->fetch('SELECT id FROM goldensite_module_jobs WHERE dedupe_key=?',[hash('sha256','marketplace_invoice:'.$invoiceId)])['id'];$mailCount=0;$mailPdf='';
$mailTransport=static function($to,$subject,$body,$attachments)use(&$mailCount,&$mailPdf){$mailCount++;$mailPdf=$attachments[0]['content'];return str_ends_with($to,'@example.test')&&str_starts_with($mailPdf,'%PDF-');};
$check(ModuleJobs::run($invoiceJob,$mailTransport)==='done'&&ModuleJobs::run($invoiceJob,$mailTransport)==='done'&&$mailCount===1,'Existing mail worker sends one PDF attachment and ignores repeated execution');
$check($db->fetch('SELECT mail_state FROM goldensite_marketplace_invoices WHERE reservation_id=?',[$invoiceId])['mail_state']==='sent','Invoice mail confirmation is persisted');
$secondInvoice=MarketplaceReservations::reserve($buyer,$product,1,bin2hex(random_bytes(16)),$billing);$db->execute("UPDATE goldensite_marketplace_reservations SET payment_provider='bank_transfer',payment_mode='test',payment_status='pending' WHERE id=?",[$secondInvoice]);MarketplacePayments::recordManual($secondInvoice,'confirm_bank','INVOICE-LOCAL-SMTP');
MarketplaceReservations::resolve($secondInvoice,'fulfilled');
$smtpState=$fixture.'/storage/invoice-smtp.json';$smtp=proc_open([PHP_BINARY,__DIR__.'/smtp-fixture.php',$smtpState,'capture'],[0=>['pipe','r'],1=>['file',$fixture.'/storage/invoice-smtp.log','a'],2=>['file',$fixture.'/storage/invoice-smtp.log','a']],$smtpPipes,$fixture);if(!is_resource($smtp))throw new RuntimeException('SMTP fixture unavailable');fclose($smtpPipes[0]);
for($wait=0;$wait<100&&!is_file($smtpState);$wait++)usleep(50000);$smtpInfo=json_decode(file_get_contents($smtpState),true);
$smtpBefore=[];foreach(['smtp_host','smtp_port','smtp_crypto','smtp_user','smtp_pass','admin_email'] as $key)$smtpBefore[$key]=Settings::get($key);
Settings::writeMany(['smtp_host'=>'127.0.0.1','smtp_port'=>(string)$smtpInfo['port'],'smtp_crypto'=>'','smtp_user'=>'','smtp_pass'=>'','admin_email'=>'billing@example.test']);
$smtpJob=$db->fetch('SELECT id FROM goldensite_module_jobs WHERE dedupe_key=?',[hash('sha256','marketplace_invoice:'.$secondInvoice)])['id'];
try{$smtpResult=ModuleJobs::run($smtpJob);}finally{Settings::writeMany($smtpBefore);proc_close($smtp);}
$mime=file_get_contents($smtpState.'.eml');$recipients=json_decode(file_get_contents($smtpState),true)['recipients'];
$check($smtpResult==='done'&&$recipients===['owner@example.test'],'Native SMTP delivers invoice only to purchase account');
$check(str_contains($mime,'Content-Type: application/pdf;')&&str_contains($mime,'.pdf')&&str_contains($mime,'JVBERi0'),'Native MIME message contains named PDF attachment');
$uncertainInvoice=MarketplaceReservations::reserve($buyer,$product,1,bin2hex(random_bytes(16)),$billing);$db->execute("UPDATE goldensite_marketplace_reservations SET payment_provider='bank_transfer',payment_mode='test',payment_status='pending' WHERE id=?",[$uncertainInvoice]);MarketplacePayments::recordManual($uncertainInvoice,'confirm_bank','INVOICE-UNCERTAIN-SMTP');
$uncertainMailJob=$db->fetch('SELECT id FROM goldensite_module_jobs WHERE dedupe_key=?',[hash('sha256','marketplace_invoice:'.$uncertainInvoice)])['id'];$mailAttempts=0;$lostMail=static function()use(&$mailAttempts){$mailAttempts++;return false;};
$check(ModuleJobs::run($uncertainMailJob,$lostMail)==='cancelled'&&ModuleJobs::run($uncertainMailJob,$lostMail)==='cancelled'&&$mailAttempts===1,'Uncertain SMTP receipt never automatically sends duplicate mail');
App\Core\MarketplaceInvoices::retryMail($uncertainInvoice);$check(ModuleJobs::run($uncertainMailJob,$mailTransport)==='done','Explicit checked resend uses the same invoice');
$sentRetryDenied=false;try{App\Core\MarketplaceInvoices::retryMail($uncertainInvoice);}catch(InvalidArgumentException){$sentRetryDenied=true;}$check($sentRetryDenied,'Completed invoice mail cannot be queued again by repeated retry');
echo 'SETTLEMENT_CHECKS='.$checks.PHP_EOL;
