# Goldensite Stickers

Disponible para Owner y Comercial. El paquete inicial Goldensite Emociones 3D contiene 25 personajes estáticos con transparencia, optimizados en WebP y con resolución máxima de 512 píxeles.

## Administración

Activa Goldensite Stickers en Módulos y extensiones y abre su configuración. Puedes instalar el paquete incluido o importar un ZIP oficial. La firma `pack.nfx` está dentro del ZIP: no requiere pegar una firma aparte.

Solo se admiten paquetes oficiales firmados con la identidad de GoldenSiteCMS. No hay carga de imágenes sueltas ni creación de paquetes de terceros desde el panel. El administrador puede ajustar etiquetas, orden, tamaño y calidad, y retirar o reactivar stickers y paquetes. Retirar conserva el historial y bloquea nuevas reacciones con ese contenido.

Optimizar parte siempre de las imágenes originales verificadas, conserva las identificaciones y no vuelve a comprimir una derivación anterior. Descargar entrega el paquete oficial original, sin las personalizaciones locales y conservando su firma.

## Integración

El foro reutiliza sus reacciones existentes. Los artículos del blog y los ecos de Social comparten el servicio de reacciones del módulo. Cada cuenta tiene una reacción por publicación; cambiarla sustituye la anterior. Las resonancias de Social y las reacciones clásicas del foro conservan su funcionamiento.

La disponibilidad del contenido, la autenticación, el mantenimiento público, los permisos y el WAF siguen bajo los controles existentes del CMS. La gestión requiere administración completa y las modificaciones llevan protección CSRF y límites de frecuencia.

## Paquetes y protección

El contenedor admite exclusivamente `pack.json`, `pack.nfx` e imágenes WebP declaradas. La firma verifica el manifiesto y este vincula cada imagen mediante SHA-256. Se rechazan firmas inválidas, contenido alterado, archivos adicionales, rutas de escape, enlaces simbólicos, imágenes animadas y tamaños fuera de los límites. Se permiten hasta 100 imágenes por paquete, 20 MB por ZIP y 500 stickers en el catálogo.

Las imágenes importadas se decodifican y se vuelven a codificar para su uso público. Los ZIP originales se conservan en el almacén privado de extensiones. Ningún paquete de stickers contiene PHP, JavaScript, HTML ni otro código ejecutable.

La clave privada y la herramienta de emisión pertenecen exclusivamente a Owner. Comercial utiliza únicamente la clave pública ya existente en el núcleo. Las firmas públicas pueden distribuirse junto con los recursos; la clave privada no forma parte de los paquetes ni del repositorio Comercial.

## Validación local

`php tests/stickers.php` comprueba las imágenes, sus referencias y los rechazos de entradas no permitidas. Las pruebas de integración deben ejecutarse en una base de datos aislada. Esta entrega de contenido requiere el nuevo módulo; no es un parche del núcleo ni se instala mediante Release & Backup.
