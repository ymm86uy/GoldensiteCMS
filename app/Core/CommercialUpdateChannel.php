<?php
namespace App\Core;

final class CommercialUpdateChannel
{
    public const BASE = 'https://goldensitecms.com/updates/commercial/';
    public const SIGNATURE_PREFIX = 'NFXF1';
    private const MAX_FEED_BYTES = 4096;

    public static function check(): ?array
    {
        if (ProductEdition::current() !== 'commercial') {
            throw new \LogicException('Este canal solo distribuye actualizaciones comerciales.');
        }
        $from=ReleaseUpdate::version();$notice=self::noticeForVersion($from);
        $offer=$notice===null?null:self::offer($notice,$from);
        self::remember($from,$notice);
        return $offer;
    }

    public static function forVersion(string $from): ?array
    {
        $notice=self::noticeForVersion($from);
        return $notice===null?null:self::offer($notice,$from);
    }

    private static function noticeForVersion(string $from): ?string
    {
        if (!self::validVersion($from)) throw new \InvalidArgumentException('Versión comercial inválida.');
        $body = '';
        $curl = curl_init(self::BASE.$from.'.nfx');
        SafeHttp::useSystemTrust($curl);
        try {
            curl_setopt_array($curl, [
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (curl_getinfo($handle, CURLINFO_RESPONSE_CODE) !== 200) return 0;
                    if (strlen($body) + strlen($chunk) > self::MAX_FEED_BYTES) return 0;
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($curl);
            $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $contentType = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
        } finally {
            unset($curl);
        }
        if ($status === 404) return null;
        if ($ok === false || $status !== 200 || stripos((string)$contentType, 'text/html') === 0) {
            throw new \RuntimeException('El canal oficial de actualizaciones no está disponible.');
        }
        return trim($body);
    }

    private static function remember(string $from,?string $notice): void
    {
        Settings::set('commercial_update_notice',json_encode(['from'=>$from,'notice'=>$notice,'verified_at'=>time(),'next_check'=>time()+3600,'unavailable'=>false],JSON_THROW_ON_ERROR));
    }

    /** Only CLI tests may supply transport; web requests always use the fixed official HTTPS channel. */
    public static function status(?callable $reader=null): array
    {
        if(ProductEdition::current()!=='commercial')throw new \LogicException('El aviso automático corresponde a Comercial.');
        if($reader!==null&&PHP_SAPI!=='cli')throw new \LogicException('Transporte no permitido.');
        $from=ReleaseUpdate::version();$now=time();$cached=json_decode(Settings::get('commercial_update_notice','{}'),true);
        if(!is_array($cached)||($cached['from']??'')!==$from||!is_int($cached['next_check']??null)||$cached['next_check']>$now+3600)$cached=[];
        $offer=null;
        if(is_string($cached['notice']??null)&&is_int($cached['verified_at']??null)&&$cached['verified_at']<=$now&&$cached['verified_at']>$now-86400){
            try{$offer=self::offer($cached['notice'],$from);}catch(\Throwable){$cached=[];}
        }elseif(($cached['notice']??null)!==null){$cached=[];}
        if(($cached['next_check']??0)<=$now&&RateLimiter::consume('commercial-update-refresh:'.$from,1,300)){
            try{
                $notice=$reader?$reader($from):self::noticeForVersion($from);
                if($notice!==null&&!is_string($notice))throw new \RuntimeException('Aviso no válido.');
                $offer=$notice===null?null:self::offer($notice,$from);
                self::remember($from,$notice);$cached=['verified_at'=>$now,'unavailable'=>false];
            }catch(\Throwable){
                $cached=['from'=>$from,'notice'=>$offer?($cached['notice']??null):null,'verified_at'=>$cached['verified_at']??0,'next_check'=>$now+300,'unavailable'=>true];
                Settings::set('commercial_update_notice',json_encode($cached,JSON_THROW_ON_ERROR));
            }
        }
        return ['installed'=>$from,'available'=>$offer!==null,'offer'=>$offer,'checked_at'=>$cached['verified_at']??0,'unavailable'=>(bool)($cached['unavailable']??false)];
    }

    public static function offer(string $code, string $from): array
    {
        $claims = LicenseCode::open($code, self::SIGNATURE_PREFIX, self::MAX_FEED_BYTES);
        $version = $claims['version'] ?? null;
        $hash = $claims['sha256'] ?? null;
        $signature = $claims['signature'] ?? null;
        if (($claims['v'] ?? null) !== 1 || ($claims['edition'] ?? null) !== 'commercial'
            || ($claims['from'] ?? null) !== $from || !self::validVersion($from)
            || !is_string($version) || !self::validVersion($version) || !version_compare($version, $from, '>')
            || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash) || !is_string($signature)) {
            throw new \InvalidArgumentException('El aviso de actualización no corresponde a esta versión comercial.');
        }
        $package = LicenseCode::open($signature, 'NFXU1', 2048);
        if (($package['v'] ?? null) !== 1 || ($package['type'] ?? null) !== 'update' || ($package['sha256'] ?? null) !== $hash) {
            throw new \InvalidArgumentException('La firma del ZIP no corresponde al aviso de actualización.');
        }
        return [
            'version' => $version,
            'url' => self::BASE.$from.'-to-'.$version.'-'.$hash.'.zip',
            'signature' => $signature,
        ];
    }

    private static function validVersion(string $version): bool
    {
        return preg_match('/^(?:0|[1-9][0-9]{0,5})(?:\.(?:0|[1-9][0-9]{0,5})){2}$/D', $version) === 1;
    }
}
