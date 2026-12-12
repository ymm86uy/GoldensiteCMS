<?php
namespace App\Core;

final class CompositionStudio
{
    public const SCHEMA='goldensite-site-1';
    public const HERO_DEFAULTS=['hero_layout'=>'split','hero_image_ratio'=>'original','hero_image_fit'=>'cover','hero_image_focus'=>'center','hero_effect'=>'none','hero_tempo'=>'normal'];
    public const HERO_OPTIONS=[
        'hero_layout'=>['split'=>'Texto e imagen a los lados','centered'=>'Editorial centrada','immersive'=>'Imagen envolvente'],
        'hero_image_ratio'=>['original'=>'Conservar diseño']+StudioBlocks::OPTIONS['image_ratio'],
        'hero_image_fit'=>StudioBlocks::OPTIONS['image_fit'],'hero_image_focus'=>StudioBlocks::OPTIONS['image_focus'],
        'hero_effect'=>StudioBlocks::EFFECTS,'hero_tempo'=>StudioBlocks::OPTIONS['tempo'],
    ];
    public const SECTIONS=[
        'services'=>['label'=>'Servicios','slug'=>'servicios','summary'=>'Presenta lo que ofreces.'],
        'about'=>['label'=>'Nosotros','slug'=>'nosotros','summary'=>'Cuenta la historia de tu negocio.'],
        'contact'=>['label'=>'Contacto','slug'=>'contacto','summary'=>'Invita a conversar con tu equipo.'],
        'projects'=>['label'=>'Proyectos','slug'=>'proyectos','summary'=>'Muestra trabajos y casos reales.'],
        'team'=>['label'=>'Equipo','slug'=>'equipo','summary'=>'Presenta a las personas de tu negocio.'],
        'testimonials'=>['label'=>'Testimonios','slug'=>'testimonios','summary'=>'Comparte opiniones reales con autorización.'],
        'faq'=>['label'=>'Preguntas frecuentes','slug'=>'preguntas-frecuentes','summary'=>'Responde las dudas habituales.'],
        'gallery'=>['label'=>'Galería','slug'=>'galeria','summary'=>'Publica un carrusel existente de Gallery & Motion FX.'],
        'booking'=>['label'=>'Reservas','slug'=>'reservas','summary'=>'Conecta con Booking & Appointments.'],
    ];
    public const COLLECTIONS=[
        'projects'=>['limit'=>3,'fields'=>['title'=>['Título',100,'text'],'text'=>['Descripción',600,'textarea'],'image'=>['Imagen',255,'image'],'image_alt'=>['Descripción de la imagen',200,'text'],'url'=>['Enlace del proyecto (opcional)',255,'url'],'cta'=>['Texto del enlace (vacío: Ver proyecto)',80,'text']]],
        'team'=>['limit'=>3,'fields'=>['name'=>['Nombre',100,'text'],'role'=>['Cargo',100,'text'],'text'=>['Presentación',500,'textarea'],'image'=>['Fotografía',255,'image'],'image_alt'=>['Descripción de la fotografía',200,'text']]],
        'testimonials'=>['limit'=>3,'fields'=>['quote'=>['Testimonio',900,'textarea'],'name'=>['Autor',100,'text'],'role'=>['Referencia o cargo (opcional)',150,'text']]],
        'faq'=>['limit'=>6,'fields'=>['question'=>['Pregunta',200,'text'],'answer'=>['Respuesta',1200,'textarea']]],
    ];
    public static function labels(): array { return array_map(static fn($section)=>$section['label'],self::SECTIONS); }
    public static function defaults(): array
    {
        $data=['schema'=>self::SCHEMA,'preset'=>'agency','font'=>'system','accent'=>'#b7f75a',
            'name'=>mb_substr(Settings::get('site_title','Tu estudio'),0,100),'eyebrow'=>'IDEAS CON DIRECCIÓN',
            'headline'=>'Tu visión. Nuestro próximo gran proyecto.','description'=>'Presenta lo que haces con claridad, personalidad y una experiencia que invite a dar el siguiente paso.',
            'cta'=>'Hablemos de tu proyecto','url'=>'/contacto','image'=>'','image_alt'=>'','logo'=>'',
            'services_title'=>'Lo que podemos hacer juntos', 'about_title'=>'Una forma diferente de hacer las cosas.',
            'about_text'=>'Cuenta quién eres, cómo trabajas y qué hace especial a tu equipo. Este espacio es para tu historia.',
            'contact_title'=>'El próximo paso empieza con una conversación.','contact_text'=>'Cuéntanos qué tienes en mente. Encontraremos juntos la mejor forma de hacerlo realidad.',
            'service_1_title'=>'Estrategia','service_1_text'=>'Define un rumbo claro para tu siguiente etapa.',
            'service_2_title'=>'Diseño','service_2_text'=>'Convierte tus ideas en una experiencia con identidad.',
            'service_3_title'=>'Desarrollo','service_3_text'=>'Haz realidad un proyecto preparado para crecer.',
            'sections'=>['services','about','contact'],'form_id'=>'0','gallery_id'=>'0','site_mode'=>'single','follow_theme'=>'0','navigation_source'=>'composition','header_layout'=>'spread','header_sticky'=>'0','block_rows'=>[],'buttons'=>[],'hero_buttons'=>[]];
        foreach (self::SECTIONS as $key=>$section) {
            $data[$key.'_slug']=$section['slug'];
            $data[$key.'_title']??=$section['label'];$data[$key.'_text']??='';
        }
        foreach (self::COLLECTIONS as $key=>$collection) $data[$key]=array_fill(0,$collection['limit'],array_fill_keys(array_keys($collection['fields']),''));
        return $data+self::HERO_DEFAULTS;
    }

    public static function guided(array $input,bool $complete=false): array
    {
        if (($input['schema']??null)==='goldensite-owner-frontpage-1' && class_exists(OwnerFrontpage::class)) return OwnerFrontpage::validate($input);
        if (($input['schema']??null)!==self::SCHEMA) throw new \InvalidArgumentException('Formato de composición desconocido.');
        $data=['schema'=>self::SCHEMA];
        $data['hero_buttons']=StudioBlocks::validateButtons($input['hero_buttons']??[],$complete);
        $buttons=$input['buttons']??[];$slots=self::buttonSlots();
        if(!is_array($buttons)||array_diff_key($buttons,$slots))throw new \InvalidArgumentException('Revisa los botones del diseño.');
        $data['buttons']=[];
        foreach($buttons as $slot=>$button){
            if(!is_array($button)||array_diff(array_keys($button),['text','url']))throw new \InvalidArgumentException('Formato de botón inválido.');
            $text=self::text($button['text']??'',80,false,'Texto del botón');$url=self::text($button['url']??'',255,false,'Destino del botón');
            if($url!==''&&!Navigation::safeUrl($url))throw new \InvalidArgumentException('Usa una dirección interna o HTTPS en los botones.');
            if($text!==''||$url!=='')$data['buttons'][$slot]=compact('text','url');
        }
        foreach(self::HERO_OPTIONS as $key=>$options){$value=$input[$key]??self::HERO_DEFAULTS[$key];if(!is_string($value)||!array_key_exists($value,$options))throw new \InvalidArgumentException('Revisa la composición y los efectos de la portada.');$data[$key]=$value;}
        foreach(['follow_theme'=>['0','1'],'navigation_source'=>['composition','menus'],'header_layout'=>['spread','center'],'header_sticky'=>['0','1']] as $key=>$allowed){$value=$input[$key]??self::defaults()[$key];if(!is_string($value)||!in_array($value,$allowed,true))throw new \InvalidArgumentException('Revisa el tema y el encabezado de la composición.');$data[$key]=$value;}
        $data['block_rows']=StudioBlocks::validate($input['block_rows']??[],$complete);
        $data['site_mode']=$input['site_mode']??'single';
        if (!is_string($data['site_mode']) || !in_array($data['site_mode'],['single','multipage'],true)) throw new \InvalidArgumentException('Selecciona una estructura de sitio válida.');
        foreach (self::SECTIONS as $section=>$info) {
            $value=$input[$section.'_slug']??$info['slug'];
            if (!is_string($value)||strlen($value)>100||!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$value)) throw new \InvalidArgumentException('Usa una dirección con letras minúsculas, números y guiones.');
            $data[$section.'_slug']=$value;
        }
        foreach (['preset'=>20,'font'=>30,'accent'=>7,'name'=>100,'eyebrow'=>80,'headline'=>200,'description'=>1500,'cta'=>60,'url'=>255,
            'image'=>255,'image_alt'=>200,'logo'=>255,'services_title'=>150,'about_title'=>180,'about_text'=>1800,'contact_title'=>180,'contact_text'=>1000,
            'service_1_title'=>100,'service_1_text'=>500,'service_2_title'=>100,'service_2_text'=>500,'service_3_title'=>100,'service_3_text'=>500,'form_id'=>10] as $key=>$max) {
            $value=$input[$key]??'';
            $multiline=in_array($key,['description','about_text','contact_text','service_1_text','service_2_text','service_3_text'],true);
            $data[$key]=self::text($value,$max,$multiline,$key);
        }
        if (!in_array($data['preset'],['agency','consulting'],true) || !isset(Typography::fonts()[$data['font']]) || !preg_match('/^#[a-f0-9]{6}$/iD',$data['accent'])
            || $data['name']==='' || $data['headline']==='' || $data['cta']==='' || !Navigation::safeUrl($data['url'])) throw new \InvalidArgumentException('Revisa el diseño, la marca, el título y el enlace de contacto.');
        $sections=$input['sections']??[];
        if (!is_array($sections) || !array_is_list($sections) || count($sections)>count(self::SECTIONS) || array_filter($sections,static fn($v)=>!is_string($v)||!isset(self::SECTIONS[$v])) || count(array_unique($sections))!==count($sections)) throw new \InvalidArgumentException('Selecciona secciones válidas sin repetirlas.');
        $data['sections']=array_values($sections);
        $slugs=array_map(static fn($section)=>$data[$section.'_slug'],$sections);
        if (count(array_unique($slugs))!==count($slugs)) throw new \InvalidArgumentException('Cada página activa necesita una dirección distinta.');
        foreach (self::SECTIONS as $section=>$info) {
            if (!in_array($section,['services','about','contact'],true)) {
                $data[$section.'_title']=self::text($input[$section.'_title']??$info['label'],180,false,$info['label']);
                $data[$section.'_text']=self::text($input[$section.'_text']??'',1200,true,$info['label']);
            }
            if (in_array($section,$sections,true) && $data[$section.'_title']==='') throw new \InvalidArgumentException('Las secciones activas necesitan un título.');
        }
        foreach (self::COLLECTIONS as $key=>$collection) {
            $items=$input[$key]??[];
            if (!is_array($items)||!array_is_list($items)||count($items)>$collection['limit']) throw new \InvalidArgumentException('Revisa la cantidad de elementos de '.$key.'.');
            $data[$key]=[];
            foreach ($items as $item) {
                if (!is_array($item)) throw new \InvalidArgumentException('Formato de bloque inválido.');
                $row=[];
                foreach ($collection['fields'] as $field=>[$label,$max,$kind]) $row[$field]=self::text($item[$field]??'',$max,$kind==='textarea',$label);
                if (($row['image']??'')!=='') { self::imagePath($row['image']);if ($row['image_alt']==='') throw new \InvalidArgumentException('Describe cada imagen del bloque.'); }
                if (($row['url']??'')!==''&&!Navigation::safeUrl($row['url'])) throw new \InvalidArgumentException('Usa enlaces internos o HTTPS en los proyectos.');
                if($complete&&$key==='projects'&&$row['cta']!==''&&$row['url']==='')throw new \InvalidArgumentException('Añade el destino del enlace del proyecto o deja su texto vacío.');
                $data[$key][]=$row;
            }
            if ($complete&&in_array($key,$sections,true)&&!self::items($data,$key)) throw new \InvalidArgumentException('Completa al menos un elemento de '.self::SECTIONS[$key]['label'].'.');
            if ($complete&&in_array($key,$sections,true)) foreach ($data[$key] as $row) if (array_filter($row,static fn($v)=>$v!=='') && !self::completeItem($key,$row)) throw new \InvalidArgumentException('Completa o vacía el elemento incompleto de '.self::SECTIONS[$key]['label'].'.');
        }
        $data['gallery_id']=self::text($input['gallery_id']??'0',10,false,'Galería');
        if (!ctype_digit($data['gallery_id'])) throw new \InvalidArgumentException('Galería inválida.');
        if (in_array('gallery',$sections,true)) {
            if ((int)$data['gallery_id']>0&&(!FrontendEngine::isModuleActive('gallery')||!Database::getInstance()->fetch("SELECT id FROM goldensite_galleries WHERE id=? AND layout_type='carousel'",[(int)$data['gallery_id']]))) throw new \InvalidArgumentException('Activa Gallery y elige un carrusel disponible con licencia válida.');
            if ($complete&&(int)$data['gallery_id']===0) throw new \InvalidArgumentException('Selecciona un carrusel para publicar la galería.');
        }
        if ($complete&&in_array('booking',$sections,true)&&!FrontendEngine::isModuleActive('booking')) throw new \InvalidArgumentException('Activa Booking & Appointments para publicar el bloque de reservas.');
        if ($data['image']!=='') { self::imagePath($data['image']); if ($data['image_alt']==='') throw new \InvalidArgumentException('Describe la imagen para quienes no pueden verla.'); }
        if ($data['logo']!=='') self::imagePath($data['logo']);
        if (!ctype_digit($data['form_id'])) throw new \InvalidArgumentException('Formulario inválido.');
        if ((int)$data['form_id']>0 && (!FrontendEngine::isModuleActive('form-builder') || !Database::getInstance()->fetch('SELECT id FROM goldensite_forms WHERE id=? AND is_active=1',[(int)$data['form_id']]))) throw new \InvalidArgumentException('Activa Form Builder y selecciona un formulario disponible.');
        if (strlen(json_encode($data,JSON_THROW_ON_ERROR))>60000) throw new \InvalidArgumentException('La composición es demasiado extensa. Reduce los textos de los bloques.');
        return $data;
    }

    private static function text(mixed $value,int $max,bool $multiline,string $label): string
    {
        if (!is_string($value)||strlen($value)>$max*4||!mb_check_encoding($value,'UTF-8')||mb_strlen($value)>$max||preg_match($multiline?'/[\x00-\x08\x0b\x0c\x0e-\x1f]/':'/[\x00-\x1f]/',$value)||preg_match('/[<>]/',$value)) throw new \InvalidArgumentException('Revisa el campo '.$label.'; usa texto sin etiquetas.');
        return trim($value);
    }

    private static function completeItem(string $key,array $item): bool
    {
        $required=match($key){'projects'=>['title'],'team'=>['name'],'testimonials'=>['quote','name'],'faq'=>['question','answer'],default=>[]};
        foreach ($required as $field) if (($item[$field]??'')==='') return false;
        return true;
    }

    public static function items(array $data,string $key): array { return array_values(array_filter($data[$key]??[],static fn($item)=>is_array($item)&&self::completeItem($key,$item))); }

    public static function buttonSlots(): array
    {
        $slots=['header'=>'Botón del encabezado','contact'=>'Botón de contacto'];
        foreach(self::SECTIONS as $section=>$info)$slots['page_'.$section]='Tarjeta de página · '.$info['label'];
        return $slots;
    }

    public static function button(array $data,string $slot,string $text,string $url): array
    {
        $override=$data['buttons'][$slot]??[];
        return ['text'=>($override['text']??'')!==''?$override['text']:$text,'url'=>($override['url']??'')!==''?$override['url']:$url];
    }

    public static function publishedSpec(): ?array
    {
        if (Settings::get('use_ai_frontend')!=='1') return null;
        return self::snapshot(Settings::get('builder_published_spec','{}'),Settings::get('custom_ai_frontend'))?:null;
    }

    public static function revision(): string
    {
        $published=Settings::get('custom_ai_frontend');
        return hash('sha256',Settings::get('builder_draft_html',$published)."\0".$published."\0".Settings::get('use_ai_frontend','0')."\0".Settings::get('builder_draft_spec','{}'));
    }

    public static function managedPages(): array
    {
        $map=json_decode(Settings::get('builder_site_pages','{}'),true,8);
        return is_array($map)?array_intersect_key($map,self::SECTIONS):[];
    }
    /** Read the published composition; never create page copies for its sections. */
    public static function publishedEntries(): array
    {
        $data=self::publishedSpec();if(!$data)return [];
        $owner=($data['schema']??'')==='goldensite-owner-frontpage-1'&&ProductEdition::current()==='owner'&&class_exists(OwnerFrontpage::class);
        if(!$owner&&($data['site_mode']??'single')==='multipage')return [];
        $labels=$owner?OwnerFrontpage::catalog()['groups']:self::labels();
        $sections=$owner?($data['blocks']??[]):($data['sections']??[]);
        $html=Settings::get('custom_ai_frontend');$entries=[];
        foreach($sections as $section) {
            if(!is_string($section)||!isset($labels[$section]))continue;
            $anchor=preg_match('~\bid=["\x27]'.preg_quote($section,'~').'["\x27]~',$html)===1;
            $entries[]=['title'=>$labels[$section],'url'=>$anchor?'/#'.$section:'/','editor'=>AdminPath::url('/admin/ai-builder').'#'.($owner?'owner-':'gs-section-').$section,'origin'=>'Sección de la portada publicada'];
        }
        if(!$owner)foreach($data['block_rows']??[] as $index=>$row)$entries[]=['title'=>$row['title']?:'Fila de bloques '.($index+1),'url'=>'/#block-row-'.($index+1),'editor'=>AdminPath::url('/admin/ai-builder').'?mode=blocks#studio-blocks','origin'=>'Fila de la composición publicada'];
        return $entries;
    }

    /** Called inside the existing studio publication transaction and row lock. */
    public static function publishPages(array $data): array
    {
        $db=Database::getInstance();
        if (!$db->getConnection()->inTransaction()) throw new \LogicException('La publicación requiere una transacción.');
        $map=self::managedPages();$preserved=0;$events=[];
        if (($data['site_mode']??'single')!=='multipage') return compact('preserved','events');
        foreach ($data['sections'] as $section) {
            $entry=$map[$section]??null;
            $old=$entry?$db->fetch('SELECT * FROM goldensite_pages WHERE id=? FOR UPDATE',[(int)($entry['id']??0)]):null;
            // Manual edits, unpublishing and deletion remain authoritative.
            if ($entry && (!$old || !hash_equals((string)($entry['revision']??''),EditorialHistory::fingerprint($old)))) { $preserved++; continue; }
            $slug=$data[$section.'_slug'];
            $collision=$db->fetch('SELECT id FROM goldensite_pages WHERE slug=? FOR UPDATE',[$slug]);
            if ($collision && (int)$collision['id']!==(int)($old['id']??0)) throw new \InvalidArgumentException('Ya existe la página «'.$slug.'». Elige otra dirección; su contenido se conserva.');
            $title=$data[$section.'_title'];
            $content=self::sectionContent($data,$section);
            if ($old) {
                $id=(int)$old['id'];
                if ($old['title']!==$title || $old['slug']!==$slug || $old['content']!==$content) {
                    EditorialHistory::record('page',$old,null);
                    $db->execute('UPDATE goldensite_pages SET title=?,slug=?,content=? WHERE id=?',[$title,$slug,$content,$id]);
                }
            } else {
                $db->execute("INSERT INTO goldensite_pages (title,slug,content,status,is_published) VALUES (?,?,?,'published',1)",[$title,$slug,$content]);
                $id=(int)$db->getConnection()->lastInsertId();
                $db->execute("INSERT INTO goldensite_menus (page_id,title,url,sort_order,visibility,is_active) VALUES (?,?,?,?,'all',1)",[$id,self::SECTIONS[$section]['label'],'/page/'.$slug,50+array_search($section,$data['sections'],true)]);
            }
            $row=$db->fetch('SELECT * FROM goldensite_pages WHERE id=?',[$id]);
            EditorialHistory::record('page',$row,Auth::user());
            $map[$section]=['id'=>$id,'revision'=>EditorialHistory::fingerprint($row)];
            if (!$old || $old['content']!==$content || $old['title']!==$title || $old['slug']!==$slug) {
                $events[]=['id'=>$id,'title'=>$title,'status'=>'published'];
                WebhookEngine::enqueue('page_published','Página publicada: '.$title);
            }
        }
        Settings::set('builder_site_pages',json_encode($map,JSON_THROW_ON_ERROR));
        return compact('preserved','events');
    }

    public static function pageLinks(array $data,bool $preview=false): array
    {
        $links=[];$map=self::managedPages();$targets=[];
        if (($data['site_mode']??'single')==='multipage') foreach (Navigation::publicItems() as $item) {
            if (!empty($item['page_id']) && (int)$item['parent_id']===0) $targets[(int)$item['page_id']]=$item['url'];
        }
        foreach ($data['sections'] as $section) {
            if (($data['site_mode']??'single')!=='multipage') { $links[$section]='/#'.$section; continue; }
            $url=$targets[(int)($map[$section]['id']??0)]??null;
            if ($url!==null) $links[$section]=$url;
            elseif ($preview) $links[$section]='/page/'.$data[$section.'_slug'];
        }
        return $links;
    }

    public static function sectionContent(array $data,string $section,bool $preview=false): string
    {
        if (!isset(self::SECTIONS[$section])) throw new \InvalidArgumentException('Página desconocida.');
        $data['sections']=[$section];$e=ConsoleView::escape(...);
        ob_start();require dirname(__DIR__,2).'/views/frontend/partials/studio-sections.php';return (string)ob_get_clean();
    }

    public static function renderGuided(array $data,?array $studioPage=null,bool $preview=false): string
    {
        if (($data['schema']??null)==='goldensite-owner-frontpage-1' && class_exists(OwnerFrontpage::class)) return OwnerFrontpage::render($data,$preview,$studioPage);
        $e=ConsoleView::escape(...);$links=self::pageLinks($data,$preview);
        ob_start();require dirname(__DIR__,2).'/views/frontend/studio-site.php';return (string)ob_get_clean();
    }

    public static function pageDocument(array $page): ?string
    {
        $data=self::publishedSpec();
        return $data ? self::renderGuided($data,$page) : null;
    }

    public static function publishedSection(string $section): string
    {
        $data=self::publishedSpec();
        if (!$data) return '';
        if (($data['schema']??'')==='goldensite-owner-frontpage-1' && class_exists(OwnerFrontpage::class)) return OwnerFrontpage::sectionContent($data,$section);
        return in_array($section,$data['sections']??[],true) ? self::sectionContent($data,$section) : '';
    }

    /** Shared frame for first-party public pages; never publishes the draft. */
    public static function publicDocument(string $title,string $content): ?string
    {
        $data=self::publishedSpec();
        return $data?self::renderGuided($data,['title'=>$title,'content'=>$content,'hide_heading'=>true]):null;
    }

    /** The caller holds the Studio row lock. Theme changes and Studio share history/publication. */
    public static function publishDocument(string $html,array $spec,string $policy,bool $replaceDraft=true): void
    {
        $db=Database::getInstance();if(!$db->getConnection()->inTransaction())throw new \LogicException('La publicación requiere una transacción.');
        $old=Settings::get('custom_ai_frontend');
        if($old!==''&&$old!==$html)$db->execute('INSERT INTO goldensite_builder_versions (html_code,created_by,composition_json) VALUES (?,?,?)',[$old,Auth::id(),Settings::get('builder_published_spec','{}')]);
        $json=json_encode($spec,JSON_THROW_ON_ERROR);
        $values=['custom_ai_frontend'=>$html,'use_ai_frontend'=>'1','builder_content_policy'=>$policy,'builder_published_spec'=>$json];
        if($replaceDraft)$values+=['builder_draft_html'=>$html,'builder_draft_spec'=>$json];
        Settings::writeMany($values);
    }

    public static function restrictedHeaders(): void
    {
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; object-src 'none'; frame-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'self'");
    }

    public static function imagePath(string $url): string
    {
        if (!preg_match('~^/uploads/[A-Za-z0-9_./% -]+\.(?:jpe?g|png|webp|gif)$~iD',$url)) throw new \InvalidArgumentException('Selecciona una imagen de la biblioteca local.');
        $path=AssetLibrary::path(rawurldecode(substr($url,9)));
        if (filesize($path)>5242880 || !@getimagesize($path)) throw new \InvalidArgumentException('Selecciona una imagen local válida de hasta 5 MB.');
        return $path;
    }

    public static function publishedTypography(): ?array
    {
        $saved=self::publishedSpec();
        if (!$saved || !isset(Typography::fonts()[$saved['font']??''])) return null;
        return ['typography_json'=>json_encode(['font'=>$saved['font'],'size'=>16,'heading'=>80],JSON_THROW_ON_ERROR)];
    }

    public static function snapshot(string $json,string $html): array
    {
        if (strlen($json)>65536) return [];
        $data=json_decode($json,true,12);
        $schema=is_array($data)?($data['schema']??null):null;
        $known=$schema===self::SCHEMA || ($schema==='goldensite-owner-frontpage-1' && ProductEdition::current()==='owner' && class_exists(OwnerFrontpage::class));
        return is_array($data) && $known && is_string($data['html_sha256']??null)
            && hash_equals($data['html_sha256'],hash('sha256',$html))?$data:[];
    }

    public static function validate(array $input): array
    {
        if (isset($input['schema'])) return self::guided($input);
        $data = [];
        foreach (['name'=>100,'headline'=>200,'eyebrow'=>80,'cta'=>60,'url'=>255,'secondary'=>60,'secondary_url'=>255,'template'=>20] as $key=>$max) {
            $data[$key] = ConsoleView::field($input,$key,$max);
        }
        foreach (['description'=>1500,'benefits'=>600] as $key=>$max) {
            $value = $input[$key]??'';
            if (!is_string($value) || strlen($value)>$max || !mb_check_encoding($value,'UTF-8')
                || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$value)) {
                throw new \InvalidArgumentException('Revisa la descripción y las ventajas del sitio.');
            }
            $data[$key] = trim($value);
        }
        if ($data['name']==='' || $data['headline']==='' || $data['cta']===''
            || !in_array($data['template'],['studio','editorial','product','theme'],true) || !Navigation::safeUrl($data['url'])) {
            throw new \InvalidArgumentException('Completa el nombre, el título, el estilo y un enlace válido para la acción principal.');
        }
        if (($data['secondary']!=='' || $data['secondary_url']!=='') && ($data['secondary']==='' || !Navigation::safeUrl($data['secondary_url']))) {
            throw new \InvalidArgumentException('La acción secundaria necesita un texto y una ruta del sitio o URL HTTPS.');
        }
        $benefits = array_values(array_filter(array_map('trim',preg_split('/\R/u',$data['benefits'])),static fn($value)=>$value!==''));
        if (count($benefits)>3 || array_filter($benefits,static fn($value)=>mb_strlen($value)>100)) {
            throw new \InvalidArgumentException('Escribe hasta tres ventajas de hasta 100 caracteres, una por línea.');
        }
        return $data;
    }

    public static function generate(array $data,bool $preview=false): string
    {
        if (($data['schema']??null)==='goldensite-owner-frontpage-1' && class_exists(OwnerFrontpage::class)) return OwnerFrontpage::render(OwnerFrontpage::validate($data),$preview);
        if (($data['schema']??null)===self::SCHEMA) {
            $data=self::guided($data);
            return self::renderGuided($data,null,$preview);
        }
        $e = ConsoleView::escape(...);
        $preset = $data['template'];
        $palettes = [
            'studio'=>['#101317','#c5ef69','#f4f5f0','#171d25','system-ui,sans-serif'],
            'editorial'=>['#f3efe7','#cc502d','#202022','#fffcf4','Georgia,serif'],
            'product'=>['#0c101f','#a89cff','#f4f5f0','#191d32','system-ui,sans-serif'],
        ];
        if ($preset==='theme') {
            $theme = ThemeService::context();
            [$bg,$accent,$fg,$surface,$font] = [$theme['bgColor'],$theme['primaryColor'],$theme['textColor'],$theme['cardBg'],$theme['fontFamily']];
        } else {
            [$bg,$accent,$fg,$surface,$font] = $palettes[$preset];
        }
        $accentInk = AdminTheme::contrast($accent);
        $title = $e($data['name']);
        $headline = $e($data['headline']);
        $description = nl2br($e($data['description']));
        $seo = $e(mb_substr(preg_replace('/\s+/u',' ',$data['description'])??'',0,160));
        $eyebrow = $e($data['eyebrow']?:$data['name']);
        $primary = '<a class="cta" href="'.$e($data['url']).'">'.$e($data['cta']).'</a>';
        $secondary = $data['secondary']===''?'':'<a class="cta secondary" href="'.$e($data['secondary_url']).'">'.$e($data['secondary']).'</a>';
        $items = '';
        foreach (array_values(array_filter(array_map('trim',preg_split('/\R/u',$data['benefits'])),static fn($value)=>$value!=='')) as $index=>$value) {
            $items .= '<li><span>'.sprintf('%02d',$index+1).'</span>'.$e($value).'</li>';
        }
        $features = $items===''?'':'<section class="features" aria-labelledby="features-title"><h2 id="features-title">Lo que ofrecemos</h2><ul>'.$items.'</ul></section>';
        $lang = $e(Locale::language());
        $year = date('Y');
        return <<<HTML
<!doctype html>
<html lang="$lang">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="$seo">
<title>$title</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:$bg;color:$fg;font-family:$font;line-height:1.55}
a{color:inherit}
a:focus-visible{outline:3px solid $accent;outline-offset:4px}
.frame{width:min(100% - 3rem,72rem);margin:auto}
header{border-bottom:1px solid #8885}
.brandbar{min-height:76px;display:flex;align-items:center;justify-content:space-between;gap:1rem}
.brand{font-weight:700;text-decoration:none}
.hero{display:grid;grid-template-columns:1.35fr 1fr;align-items:center;gap:clamp(2rem,6vw,6rem);padding-block:clamp(3.5rem,8vw,7rem)}
.eyebrow{font:700 .75rem system-ui;letter-spacing:.16em;text-transform:uppercase;color:$accent}
h1{font-size:clamp(2.75rem,7vw,6.4rem);line-height:1;letter-spacing:-.045em;margin:.6em 0 .4em;overflow-wrap:anywhere}
.copy{font-size:clamp(1rem,1.8vw,1.25rem);max-width:48ch}
.actions{display:flex;flex-wrap:wrap;gap:.75rem;margin-top:2rem}
.cta{display:inline-block;padding:.85rem 1.15rem;background:$accent;color:$accentInk;border:1px solid $accent;border-radius:.55rem;text-decoration:none;font-weight:700}
.cta.secondary{background:transparent;color:$fg}
.art{aspect-ratio:1;border-radius:42% 8% 38% 6%;background:$accent;position:relative;overflow:hidden}
.art:before,.art:after{content:'';position:absolute;inset:12%;border:1px solid #1118;border-radius:50%}
.art:after{inset:27%;border-radius:4px;transform:rotate(30deg)}
.editorial .hero{grid-template-columns:minmax(0,1fr);border-bottom:1px solid #8885;text-align:center}
.editorial .hero .art{display:none}
.editorial .copy{margin-inline:auto}
.editorial .actions{justify-content:center}
.product .art{border-radius:1.5rem;transform:rotate(-4deg);box-shadow:0 1rem 3rem #0005}
.features{padding-bottom:3rem}
.features ul{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:1rem;padding:0;list-style:none}
.features li{padding:1.25rem;border-radius:.65rem;background:$surface;border:1px solid #8885;overflow-wrap:anywhere}
.features li span{display:block;color:$accent;font:700 .8rem system-ui;margin-bottom:.5rem}
footer{border-top:1px solid #8885;padding-block:1.5rem}
@media(max-width:700px){.hero{grid-template-columns:1fr}.art{max-width:270px}}
</style>
</head>
<body class="$preset">
<header><div class="frame brandbar"><a class="brand" href="/">$title</a><a href="/contacto">Contacto</a></div></header>
<main class="frame">
<section class="hero"><div><p class="eyebrow">$eyebrow</p><h1>$headline</h1><p class="copy">$description</p><div class="actions">$primary$secondary</div></div><div class="art" aria-hidden="true"></div></section>
$features
</main>
<footer><div class="frame">$title · $year</div></footer>
</body>
</html>
HTML;
    }
}
