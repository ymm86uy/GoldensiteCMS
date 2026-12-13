<?php
// Ephemeral IdP and provisioning token. No external service or real accounts.
$entAdminCookie = $cookie;
$entCsrf = installCsrf(installRequest('/admin/sso'));
$entOpenSsl = $fixture.'/storage/fixture-openssl.cnf';
file_put_contents($entOpenSsl,"[req]\ndistinguished_name=dn\n[dn]\ncommonName=Name\n");
$entOptions = ['config'=>$entOpenSsl,'digest_alg'=>'sha256','private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA];
$entKey = openssl_pkey_new($entOptions);
$entCsr = $entKey ? openssl_csr_new(['commonName'=>'Goldensite Fixture IdP'],$entKey,$entOptions) : false;
$entCertObj = $entCsr ? openssl_csr_sign($entCsr,null,$entKey,2,$entOptions) : false;
checkInstall($entCertObj!==false,'No se genera el certificado efímero del proveedor de prueba.');
openssl_x509_export($entCertObj,$entCert);
openssl_pkey_export($entKey,$entPem,null,$entOptions);
$entIssuer = 'urn:goldensite:test:idp';
$entOrigin = $fixtureOrigin;
$entSave = static fn(array $fields) => installRequest('/admin/sso/save',['csrf_token'=>$entCsrf,'current_password'=>$password]+$fields);
checkInstall($entSave(['action'=>'saml','enabled'=>'1','issuer'=>$entIssuer,'url'=>$entOrigin.'/fixture-idp','cert'=>$entCert])['status']===303, 'No se guarda la configuración empresarial.');
checkInstall(str_contains(installRequest('/login/saml/metadata')['body'],'AssertionConsumerService'), 'Los metadatos SAML no están disponibles.');
$entSave(['action'=>'scim_rotate']);
$entPanel = installRequest('/admin/sso')['body'];
preg_match('/readonly value="([a-f0-9]{64})" autocomplete="off"/',$entPanel,$entSecret);
checkInstall(isset($entSecret[1]) && !str_contains(installRequest('/admin/sso')['body'],$entSecret[1]), 'El token SCIM no se entrega una sola vez.');
$entRequest = static function(string $method,string $path,?array $body=null,?string $token=null) use ($entOrigin): array {
    $curl = curl_init($entOrigin.'/api/scim/v2'.$path);
    $headers = ['Content-Type: application/scim+json'];
    if ($token!==null) $headers[] = 'Authorization: Bearer '.$token;
    curl_setopt_array($curl,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,CURLOPT_TIMEOUT=>10]);
    if ($body!==null) curl_setopt($curl,CURLOPT_POSTFIELDS,json_encode($body,JSON_THROW_ON_ERROR));
    $result = curl_exec($curl);
    $status = curl_getinfo($curl,CURLINFO_HTTP_CODE);
    curl_close($curl);
    return [$status,json_decode((string)$result,true)];
};
checkInstall($entRequest('GET','/Users')[0]===401,'SCIM permite consultas sin token.');
$entName = 'saml-fixture@example.test';
[$entStatus,$entUser] = $entRequest('POST','/Users',['schemas'=>['urn:ietf:params:scim:schemas:core:2.0:User'],'userName'=>$entName,'externalId'=>'fixture-123','displayName'=>'Enterprise Fixture'],$entSecret[1]);
checkInstall($entStatus===201 && $entUser['active']===true,'SCIM no aprovisiona al usuario. HTTP '.$entStatus);
$entUserPath = '/Users/'.$entUser['id'];
checkInstall($entRequest('GET','/Users?filter='.rawurlencode('userName eq "'.$entName.'"'),null,$entSecret[1])[1]['totalResults']===1,'El filtro SCIM no encuentra el usuario.');
checkInstall($entRequest('POST','/Users',['userName'=>'owner@example.test'],$entSecret[1])[0]===409,'SCIM puede apropiarse de una cuenta existente.');
$cookie = $fixture.'/storage/enterprise-saml.cookie';
$entFlow = installRequest('/login/saml');
preg_match('/^Location:\s*(.+)$/mi',$entFlow['headers'],$entLocation);
parse_str(parse_url(trim($entLocation[1]??''),PHP_URL_QUERY)?:'',$entQuery);
$entRequestDoc = new DOMDocument();
$entRequestDoc->loadXML(gzinflate(base64_decode($entQuery['SAMLRequest'])));
$entReqId = $entRequestDoc->documentElement->getAttribute('ID');
$entNow = gmdate('Y-m-d\TH:i:s\Z');
$entEnd = gmdate('Y-m-d\TH:i:s\Z',time()+180);
$entAcs = $entOrigin.'/login/saml/acs';
$entAudience = $entOrigin.'/login/saml/metadata';
$entAssertion = <<<XML
<saml:Assertion xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_assertion-fixture" Version="2.0" IssueInstant="$entNow">
<saml:Issuer>$entIssuer</saml:Issuer>
<saml:Subject><saml:NameID>$entName</saml:NameID><saml:SubjectConfirmation Method="urn:oasis:names:tc:SAML:2.0:cm:bearer"><saml:SubjectConfirmationData InResponseTo="$entReqId" NotOnOrAfter="$entEnd" Recipient="$entAcs"/></saml:SubjectConfirmation></saml:Subject>
<saml:Conditions NotOnOrAfter="$entEnd"><saml:AudienceRestriction><saml:Audience>$entAudience</saml:Audience></saml:AudienceRestriction></saml:Conditions>
<saml:AuthnStatement AuthnInstant="$entNow"><saml:AuthnContext><saml:AuthnContextClassRef>urn:oasis:names:tc:SAML:2.0:ac:classes:PasswordProtectedTransport</saml:AuthnContextClassRef></saml:AuthnContext></saml:AuthnStatement>
</saml:Assertion>
XML;
$entDoc = new DOMDocument();
$entDoc->loadXML($entAssertion);
$entDs = new RobRichards\XMLSecLibs\XMLSecurityDSig();
$entDs->setCanonicalMethod(RobRichards\XMLSecLibs\XMLSecurityDSig::EXC_C14N);
$entDs->addReference($entDoc->documentElement,RobRichards\XMLSecLibs\XMLSecurityDSig::SHA256,['http://www.w3.org/2000/09/xmldsig#enveloped-signature',RobRichards\XMLSecLibs\XMLSecurityDSig::EXC_C14N],['id_name'=>'ID','overwrite'=>false]);
$entSigning = new RobRichards\XMLSecLibs\XMLSecurityKey(RobRichards\XMLSecLibs\XMLSecurityKey::RSA_SHA256,['type'=>'private']);
$entSigning->loadKey($entPem);
$entDs->sign($entSigning);
$entDs->add509Cert($entCert);
$entDs->insertSignature($entDoc->documentElement,$entDoc->documentElement->getElementsByTagNameNS('urn:oasis:names:tc:SAML:2.0:assertion','Subject')->item(0));
$entAssertion = $entDoc->saveXML($entDoc->documentElement);
$entResponse = <<<XML
<samlp:Response xmlns:samlp="urn:oasis:names:tc:SAML:2.0:protocol" xmlns:saml="urn:oasis:names:tc:SAML:2.0:assertion" ID="_response-fixture" Version="2.0" IssueInstant="$entNow" Destination="$entAcs" InResponseTo="$entReqId">
<saml:Issuer>$entIssuer</saml:Issuer><samlp:Status><samlp:StatusCode Value="urn:oasis:names:tc:SAML:2.0:status:Success"/></samlp:Status>$entAssertion</samlp:Response>
XML;
$entSigned = OneLogin\Saml2\Utils::addSign($entResponse,$entPem,$entCert);
$entPost = ['RelayState'=>$entQuery['RelayState'],'SAMLResponse'=>base64_encode($entSigned)];
$entLogin = installRequest('/login/saml/acs',$entPost);
checkInstall($entLogin['status']===303 && str_contains($entLogin['headers'],'Location: /mi-cuenta'),'El IdP firmado no inicia sesión. HTTP '.$entLogin['status']);
checkInstall(installRequest('/login/saml/acs',$entPost)['status']===403,'La respuesta SAML se puede reutilizar.');
$entPatch = ['schemas'=>['urn:ietf:params:scim:api:messages:2.0:PatchOp'],'Operations'=>[['op'=>'Replace','path'=>'active','value'=>false]]];
checkInstall($entRequest('PATCH',$entUserPath,$entPatch,$entSecret[1])[0]===200,'SCIM no desactiva el usuario.');
checkInstall(installRequest('/mi-cuenta')['status']===302,'La desactivación SCIM conserva una sesión abierta.');
checkInstall($entRequest('DELETE',$entUserPath,null,$entSecret[1])[0]===204 && $entRequest('GET',$entUserPath,null,$entSecret[1])[0]===404,'SCIM no retira la identidad.');
$cookie = $entAdminCookie;
$entSave(['action'=>'scim_disable']);
checkInstall($entRequest('GET','/Users',null,$entSecret[1])[0]===404,'Revocar el token no deshabilita SCIM.');
