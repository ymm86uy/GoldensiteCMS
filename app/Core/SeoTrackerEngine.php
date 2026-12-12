<?php

namespace App\Core;

use Modules\GoldensiteGdprBanner\GdprModule;

class SeoTrackerEngine
{
    /** One configured origin for redirects, canonical links and the existing sitemap. */
    public static function baseUrl(?string $configured=null): ?string
    {
        $url=$configured??Environment::get('APP_URL');
        if($url===''&&$configured===null)$url=Settings::get('site_url');
        if(strlen($url)>2048||preg_match('/[\x00-\x20\\\\]/',$url)||!filter_var($url,FILTER_VALIDATE_URL))return null;
        $p=parse_url($url);
        if(!$p||!in_array($p['scheme']??'',['http','https'],true)||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])||!in_array($p['path']??'',['','/'],true))return null;
        $host=strtolower($p['host']??'');$plain=trim($host,'[]');
        if($host===''||(!filter_var($plain,FILTER_VALIDATE_IP)&&!filter_var($host,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)))return null;
        $port=$p['port']??($p['scheme']==='https'?443:80);
        if($port<1||$port>65535)return null;
        return $p['scheme'].'://'.$host.(($p['scheme']==='https'&&$port===443)||($p['scheme']==='http'&&$port===80)?'':':'.$port);
    }

    public static function canonicalUrl(string $uri,?string $configured=null): ?string
    {
        $base=self::baseUrl($configured);
        if(!$base||$uri===''||$uri[0]!=='/'||str_starts_with($uri,'//')||preg_match('/[\x00-\x20\\\\#]/',$uri))return null;
        $path=parse_url($uri,PHP_URL_PATH);
        return is_string($path)?$base.$path:null;
    }

    public static function redirectTarget(array $server,?string $configured=null): ?string
    {
        if(!in_array(strtoupper($server['REQUEST_METHOD']??'GET'),['GET','HEAD'],true))return null;
        $base=self::baseUrl($configured);if(!$base)return null;$p=parse_url($base);$host=$p['host'];
        if($host==='localhost'||filter_var(trim($host,'[]'),FILTER_VALIDATE_IP)||!str_contains($host,'.'))return null;
        $requestHost=strtolower($server['HTTP_HOST']??'');
        if(!preg_match('/^([a-z0-9.-]+)(?::([0-9]{1,5}))?$/D',$requestHost,$m))return null;
        $bare=str_starts_with($host,'www.')?substr($host,4):$host;
        if(!in_array($m[1],[$bare,'www.'.$bare],true))return null;
        $scheme=in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true)?'https':'http';
        foreach(array_slice(explode(',',Environment::get('GOLDENSITE_TRUSTED_PROXIES')),0,20) as $proxy){
            if(\App\Security\IpRange::contains(trim($proxy),$server['REMOTE_ADDR']??'')&&in_array($server['HTTP_X_FORWARDED_PROTO']??'',['http','https'],true)){$scheme=$server['HTTP_X_FORWARDED_PROTO'];break;}
        }
        $requestPort=isset($m[2])?(int)$m[2]:($scheme==='https'?443:80);$expectedPort=$p['port']??($p['scheme']==='https'?443:80);
        if($m[1]===$host&&$scheme===$p['scheme']&&$requestPort===$expectedPort)return null;
        $uri=$server['REQUEST_URI']??'/';
        if(strlen($uri)>8192||self::canonicalUrl($uri,$base)===null)return null;
        return $base.$uri;
    }

    public static function decorateCanonical(string $html,string $uri): string
    {
        $url=self::canonicalUrl($uri);
        if(!$url)return $html;
        preg_match_all('~<link\b[^>]*>~i',$html,$links);
        foreach($links[0] as $link){
            if(preg_match('~\srel\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~i',$link,$rel)){
                $tokens=preg_split('/\s+/',strtolower(trim(($rel[1]??'')?:($rel[2]??'')?:($rel[3]??''))));
                if(in_array('canonical',$tokens,true))return $html;
            }
        }
        $head=stripos($html,'</head>');
        return $head===false?$html:substr_replace($html,'<link rel="canonical" href="'.htmlspecialchars($url,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">',$head,0);
    }
    /**
     * Valida si la licencia del plugin SEO & Analytics Tracker PRO está activa
     */
    public static function isLicenseValid(): bool
    {
        return FrontendEngine::isModuleActive('seo-analytics');
    }

    /**
     * Inyecta Metadatos OpenGraph, Twitter Cards, Canonical y Scripts en el <head>
     */
    public static function renderHeadTags(string $pageTitle = '', string $description = '', string $ogImage = ''): string
    {
        if (!self::isLicenseValid()) {
            return "<!-- Goldensite SEO & Analytics Tracker PRO: Licencia inactiva o no registrada -->\n";
        }

        $siteSettings = FrontendEngine::getSettings();
        $siteName     = $siteSettings['site_title'] ?? 'GoldenSiteCMS';
        $defaultDesc = $siteSettings['site_description'] ?? 'Sitio desarrollado con GoldenSiteCMS Engine.';
        
        $finalTitle = !empty($pageTitle) ? $pageTitle : $siteName;
        $finalDesc  = !empty($description) ? $description : $defaultDesc;

        $currentUrl = self::canonicalUrl($_SERVER['REQUEST_URI']??'/')??'';

        $gaId       = Settings::get('seo_ga_id', ''); // ID de Google Analytics (ej. G-XXXXXXX)
        $customCode = Settings::get('seo_header_scripts', ''); // Scripts personalizados en header

        $html = "\n<!-- Goldensite SEO & Analytics Tracker PRO Injections -->\n";
        $html .= "<meta name=\"description\" content=\"" . htmlspecialchars($finalDesc) . "\" />\n";

        // Open Graph
        $html .= "<meta property=\"og:title\" content=\"" . htmlspecialchars($finalTitle) . "\" />\n";
        $html .= "<meta property=\"og:description\" content=\"" . htmlspecialchars($finalDesc) . "\" />\n";
        $html .= "<meta property=\"og:type\" content=\"website\" />\n";
        $html .= "<meta property=\"og:url\" content=\"" . htmlspecialchars($currentUrl) . "\" />\n";
        if (!empty($ogImage)) {
            $html .= "<meta property=\"og:image\" content=\"" . htmlspecialchars($ogImage) . "\" />\n";
        }

        // Twitter Cards
        $html .= "<meta name=\"twitter:card\" content=\"summary_large_image\" />\n";
        $html .= "<meta name=\"twitter:title\" content=\"" . htmlspecialchars($finalTitle) . "\" />\n";
        $html .= "<meta name=\"twitter:description\" content=\"" . htmlspecialchars($finalDesc) . "\" />\n";

        // Google Analytics Script
        $optional = GdprModule::permitsOptional();
        if ($optional && preg_match('/^(?:G|UA)-[A-Z0-9-]{4,40}$/D', $gaId)) {
            $html .= "<!-- Global site tag (gtag.js) - Google Analytics -->\n";
            $html .= "<script async src=\"https://www.googletagmanager.com/gtag/js?id=" . htmlspecialchars($gaId) . "\"></script>\n";
            $html .= "<script>\n  window.dataLayer = window.dataLayer || [];\n  function gtag(){dataLayer.push(arguments);}\n  gtag('js', new Date());\n  gtag('config', '" . htmlspecialchars($gaId) . "');\n</script>\n";
        }

        // Scripts Personalizados del Administrador
        if ($optional && $customCode !== '') {
            $html .= $customCode . "\n";
        }

        $html .= "<!-- End Goldensite SEO & Analytics Tracker PRO -->\n\n";

        return $html;
    }
}
