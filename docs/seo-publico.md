# SEO público y dominio principal

Owner y Comercial comparten el generador de robots/sitemap y SeoTrackerEngine. Las rutas públicas `/robots.txt`, `/sitemap.xml`, `/sitemap-core.xml` y los fragmentos de biblioteca no requieren una licencia. El acceso administrativo, el WAF y las licencias de otras funciones conservan sus controles.

`APP_URL` define el origen principal. Debe contener protocolo y dominio reales, sin credenciales, consulta ni fragmento. Si no está definido, se utiliza el ajuste existente `site_url`. El instalador configura la URL de la instalación. Para GoldenSiteCMS Owner en producción, la configuración comprobada es `https://goldensitecms.com`.

Las solicitudes GET y HEAD a las variantes HTTP/HTTPS y con/sin www del mismo dominio se redirigen con 308 al origen configurado, conservando ruta y consulta. No se redirigen cargas POST, dominios ajenos ni instalaciones de localhost o por IP. No se construyen destinos desde Host o X-Forwarded-Host. X-Forwarded-Proto solo se utiliza si la dirección del proxy pertenece a `GOLDENSITE_TRUSTED_PROXIES`, configurado explícitamente por el administrador del servidor.

El router gestiona las páginas y rutas del CMS. Los archivos estáticos servidos directamente por Apache o Nginx y los canales servidos fuera del router requieren que el alojamiento aplique también la dirección principal; esa regla se debe adaptar al dominio real del cliente, sin incorporar el dominio del fabricante a Comercial. La redirección de páginas, robots y sitemap queda cubierta por el núcleo.

Las páginas públicas correctas incorporan una única etiqueta canónica a partir del origen configurado; una etiqueta existente se conserva. Los parámetros de seguimiento no se incorporan a esta etiqueta. Los encabezados de seguridad y la protección de rutas privadas siguen activos.

El sitemap incluye contenido publicado y evita volver a anunciar artículos heredados cuando un contenido canónico con el mismo slug los sustituye. Owner incluye su página de módulos. Robots anuncia el sitemap del origen principal y contempla la ruta administrativa personalizada. Las reglas personalizadas se conservan.

En mantenimiento, robots permanece disponible. El sitemap y las páginas siguen respetando la respuesta temporal 503 del mantenimiento. El contenido privado o los borradores no se publican por habilitar estas rutas.

Después de instalar la actualización, comprobar GET y HEAD en robots/sitemap, las redirecciones de dominio, las páginas principales y el acceso administrativo. En Search Console, verificar el dominio y enviar el sitemap accesible; la indexación y la posición en resultados dependen del buscador.
