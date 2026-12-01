# Crear un sitio con el Estudio de composición

La edición Comercial incorpora desde 1.0.40 un recorrido visual dentro del estudio existente, en `/admin/ai-builder`. No requiere instalar otro constructor. La edición Owner conserva su entrada avanzada habitual.

## Recorrido

### Sitios con varias páginas desde 1.0.43

El selector **Estructura de tu web** conserva la portada con secciones y añade **Inicio y páginas independientes**. Cada sección activa genera una página en el almacén editorial existente, con dirección `/page/{dirección}` configurable y un enlace vinculado en Navegación. No hay tablas ni usuarios paralelos. La vista previa permite revisar Inicio, Servicios, Nosotros o Contacto sin publicar.

Guardar el borrador no crea páginas ni menús públicos. Publicar exige la contraseña del administrador completo y la revisión vigente. La portada, las páginas nuevas, sus historiales y enlaces se guardan en la misma transacción. Si una dirección corresponde a una página ajena, se cancela toda la publicación y se solicita otra dirección. No se adopta ni reemplaza ese contenido automáticamente.

Las páginas generadas comparten nombre, logotipo, diseño, colores y tipografía de la composición publicada. Utilizan los procesadores actuales de formularios, contenido protegido y presentación pública. Los enlaces de la portada siguen la dirección vigente y omiten páginas retiradas o eliminadas. La política de scripts restringida se mantiene también en estas páginas.

Cada página puede editarse en Páginas. El Estudio conserva una referencia al documento y su revisión, sin duplicar su contenido en otra base de datos. Si el documento cambia, se retira o se elimina desde Páginas, una publicación posterior del Estudio conserva esa decisión y avisa al administrador. Las páginas sin cambios independientes pueden actualizarse desde el Estudio sin duplicar documentos ni menús. Las páginas independientes editadas conservan la marca compartida mientras el modo multipágina esté publicado.

Cambiar a portada única o desactivar una sección no elimina ni retira automáticamente documentos existentes: se administran desde Páginas y Navegación. El historial de portadas recupera la composición como borrador; no restaura en lote el historial de las páginas. Cada documento utiliza EditorialHistory y su recuperación editorial habitual. Para enlazar el botón principal con una nueva página, utiliza su dirección `/page/{dirección}`.

Esta entrega mantiene las tres secciones existentes; no incorpora todavía una biblioteca adicional de bloques, autoguardado ni selección visual de otros módulos. La edición Owner conserva su entrada avanzada predeterminada y la compatibilidad de presentación compartida.

1. Elige **Estudio creativo** o **Consultoría**. Son composiciones distintas, con una dirección clara y otra oscura.
2. Define nombre, color y tipografía. Selecciona un logotipo y una imagen desde la biblioteca o súbelos con el cargador nativo. Si no eliges imagen, se usa una composición gráfica local.
3. Edita la presentación, servicios, nosotros y contacto. Puedes activar secciones y cambiar su orden con las flechas, también usando el teclado.
4. Guarda el borrador. La portada publicada permanece vigente hasta confirmar una publicación.
5. Revisa escritorio, tableta y móvil. Un administrador completo puede publicar confirmando su contraseña actual.

En 1.0.40 el recorrido componía una portada de una página. Desde 1.0.43 se puede elegir el modo multipágina descrito arriba. Las páginas internas siguen siendo documentos del editor de Páginas existente.

## Módulos y medios existentes

La sección de contacto permite elegir formularios activos de Goldensite Form Builder. La portada guarda su código corto; el módulo genera el formulario y su token en cada visita. No se persiste un token administrativo en el documento publicado. En la vista previa se muestra una indicación del formulario, con envíos y scripts bloqueados.

Las imágenes pasan por el antivirus global y `Uploader`/`UploadGuard`, como las demás cargas del sitio. Se aceptan imágenes locales de hasta 5 MB. La protección del servidor puede rechazar o impedir una carga; el editor no la omite. Las imágenes nuevas quedan en la misma biblioteca, con nombres generados. Las cargas no guardan ni publican automáticamente el borrador.

No se activan módulos, cambian licencias ni incorporan proveedores externos. Los enlaces de acción admiten rutas internas y HTTPS. El logotipo y la imagen principal deben resolverse dentro del almacenamiento público permitido; no se admiten URL externas ni recorridos de directorios para imágenes.

## Borradores, código e historial

Se conservan el editor avanzado y los cuatro generadores anteriores. Si existe un borrador avanzado, el recorrido visual exige confirmar que deseas sustituir ese borrador; no convierte ni reemplaza silenciosamente el HTML existente.

La composición utiliza `builder_draft_html` y `builder_draft_spec`. La publicación guarda `builder_published_spec` vinculado por SHA-256 al HTML publicado, para mantener su tipografía incluso si cambia un borrador. Se reutiliza la tabla `goldensite_builder_versions`, ampliada de forma aditiva con `composition_json` nullable. Las versiones previas sin metadatos siguen siendo recuperables como HTML.

Recuperar una versión la convierte en borrador y no cambia el sitio público. Para una versión guiada se recuperan también sus campos y orden de secciones. Si se edita manualmente su HTML y deja de coincidir con la composición registrada, se conserva como documento avanzado, sin atribuirle unos campos visuales que ya no lo describen.

## Protecciones y límites

Todos los cambios mantienen autenticación, permisos y CSRF. El guardado guiado exige la revisión vigente y rechaza sobrescrituras desde otra pestaña. Solo un administrador completo publica; el modo guiado siempre usa publicación restringida sin habilitar scripts de confianza.

La vista previa usa el mismo renderizador del diseño. Está en un iframe sin privilegios, con scripts y envíos bloqueados y acceso limitado a imágenes públicas locales. La previsualización está limitada a 60 solicitudes por cuenta/minuto y la subida a 30 por cuenta/hora, además de los límites del WAF. No hay autoguardado: el estado indica cambios pendientes hasta que se guarda o publica y el navegador avisa al salir con cambios.

Las capacidades de galerías, reservas, eventos y otros módulos se mantienen en sus implementaciones actuales. Esta entrega no los replica como secciones independientes ni aplica cambios al servidor de producción.
