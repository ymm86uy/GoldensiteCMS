# Crear un sitio con el Estudio de composición

## Estudio por bloques en desarrollo local

El enlace **Estudio por bloques** abre `/admin/ai-builder?mode=blocks` en ambas ediciones. Es otra forma de editar la misma composición guiada: conserva autenticación, CSRF, medios, historial, conflictos, autoguardado y publicación protegida. No instala otro constructor ni utiliza una base de datos paralela.

Permite añadir hasta 12 filas, cada una con una a cuatro columnas. Las columnas admiten encabezado, texto, imagen local con descripción y botón interno/HTTPS. Se pueden duplicar, quitar y ordenar filas con botones utilizables mediante teclado. Reducir las columnas visibles conserva sus datos; aumentar su número los recupera. Las filas se añaden después de las secciones de la biblioteca y permanecen en la portada incluso cuando las secciones nativas se publican como páginas independientes.

El catálogo inicial incluye entrada suave, entrada inferior/lateral, acercamiento y revelado ligado al desplazamiento cuando el navegador lo admite; también elevación, ampliación, resplandor e inclinación al pasar el mouse. El movimiento reducido desactiva animaciones y transformaciones. No se admite introducir scripts o CSS arbitrarios desde estos selectores.

El encabezado puede distribuir marca y menú a los lados o centrarlos, y permanecer visible al desplazarse. La navegación puede usar los enlaces de la composición o la fuente existente de Navegación, con sus permisos y validación de destinos. Las imágenes usan el selector y cargador actuales, incluido el control global de cargas.

**Seguir el tema** vincula fondo y acento al tema activo. Al aplicar otro tema desde Identidad visual conservando la composición, se vuelve a publicar la identidad mediante el mismo historial y transacción; los borradores pendientes se respetan. La tipografía sigue disponible en los controles de marca.

Entrar desde una portada Owner diferente no reemplaza su borrador ni publica. La sustitución exige una confirmación explícita en el formulario y un guardado manual; el autoguardado permanece pausado hasta entonces. Las filas publicadas se reflejan en Páginas como partes de la portada, sin crear documentos duplicados.

En el modo de bloques, la vista previa permite seleccionar una fila o columna para abrir su campo de edición en el panel. Los tiradores del encabezado de cada fila permiten cambiar su orden mediante arrastre, conservando también Subir/Bajar para teclado y dispositivos sin arrastre. **Recuperar última fila retirada** restaura su contenido y posición mientras continúas en la misma pestaña. Esta recuperación es temporal; no sustituye al guardado ni al historial.

La selección utiliza un puente propio dentro del iframe, permitido mediante una huella criptográfica exacta. El iframe sigue sin permiso de mismo origen, formularios o navegación superior. Los scripts y atributos de evento del contenido se eliminan; sus mensajes se descartan salvo que procedan del iframe vigente, con el token de esa vista y un índice válido. El puente solo selecciona controles, no guarda ni publica. El editor anterior mantiene sus scripts bloqueados.

También puedes escribir directamente en el título de cada fila, encabezados y párrafos de sus columnas. Al pulsar estos textos, el lienzo permite introducir texto plano y sincroniza los campos del mismo formulario. Los textos vacíos muestran una indicación de edición que no se publica. Los enlaces, imágenes y ajustes de diseño se administran desde los controles del panel.

La vista no se sustituye mientras escribes, para conservar el cursor. Al salir del texto se solicita una vista nueva desde el renderizador habitual. El autoguardado mantiene su comportamiento de borrador y sus límites; si estás cambiando desde otro editor, permanece pausado hasta confirmar el cambio y guardar manualmente. Pegar contenido conserva solo texto plano, sin ejecutar HTML. Los títulos admiten hasta 180 caracteres y los párrafos hasta 1500, con la misma validación del servidor.

El puente solo acepta cambios de texto en estos campos conocidos y mantiene los controles de ventana, token e índices. Reorganizar las filas invalida los mensajes de la vista anterior hasta que se genera otra. Ningún mensaje del lienzo publica contenido ni evita CSRF, permisos, revisión o contraseña de publicación.

Cada columna del lienzo incorpora un tirador para trasladar su contenido completo a otra columna visible, dentro de la misma fila o entre filas. Si el destino tiene contenido, ambos se intercambian; si está vacío, el origen queda vacío. Se conservan encabezado, párrafo, imagen, descripción, botón y enlace. La distribución y los efectos pertenecen a la fila y no se trasladan con el contenido.

Como alternativa al arrastre, usa **Seleccionar contenido para mover** en el panel y después **Intercambiar aquí** en el destino. Ambas acciones utilizan una única función sobre los controles del formulario existente. **Cancelar selección** o **Cancelar movimiento de contenido** termina la selección sin modificar los campos. No se admiten destinos ocultos, inexistentes ni arrastres externos.

Durante el arrastre se conserva la vista previa. Sus mensajes requieren la ventana emisora, el origen opaco, el token vigente y los índices válidos de origen y destino. El intercambio no añade otro almacén, guardado ni historial. Los bloques anidados y una biblioteca de componentes vinculados quedan para fases posteriores. No se presenta como una implementación de todos los efectos existentes ni como una entrega publicada.

## Controles de imagen Owner en desarrollo local

El Estudio Owner conserva su editor, publicación e historial. En las imágenes del catálogo mostradas como elementos de imagen, el apartado **Proporción y encuadre de esta imagen** permite elegir la proporción de escritorio y móvil, el ajuste de recorte y un punto focal entre 0 y 100. La opción **Conservar** mantiene el diseño anterior. Los fondos y recursos de otras interacciones no reciben controles que no puedan aplicar.

**Aplicar estos porcentajes** activa el punto focal; 50/50 centra explícitamente la imagen. **Mostrar completa** conserva toda la imagen dentro del marco y puede dejar espacio libre. **Rellenar y recortar** ocupa el marco y utiliza el punto focal para orientar el recorte.

Revisa los dos tamaños con **Actualizar vista**. El marco Owner de escritorio usa 1280 px, tableta 768 y móvil 390; si no cabe en el panel, puede desplazarse horizontalmente. Guardar el borrador conserva estas preferencias dentro de la misma composición y no publica. Los diseños anteriores sin preferencias de encuadre siguen siendo válidos.

Estos controles están en pruebas locales y no constituyen una versión publicada.

La edición Comercial incorpora desde 1.0.40 un recorrido visual dentro del estudio existente, en `/admin/ai-builder`. No requiere instalar otro constructor. La edición Owner conserva su entrada avanzada habitual.

## Recorrido

### Biblioteca de secciones desde 1.0.44

El mismo Estudio ofrece nueve secciones: Servicios, Nosotros, Contacto, Proyectos, Equipo, Testimonios, Preguntas frecuentes, Galería y Reservas. Las seis incorporaciones están desactivadas de forma predeterminada. Pueden ordenarse y utilizarse en una portada única o como páginas independientes, con las mismas reglas de conservación de contenido, historial y conflictos de la versión 1.0.43.

Proyectos admite hasta tres tarjetas con título, descripción, imagen local, texto alternativo y enlace interno o HTTPS. Equipo admite hasta tres perfiles; Testimonios, hasta tres opiniones con autor; Preguntas frecuentes, hasta seis pares de pregunta y respuesta, con controles nativos accesibles que no necesitan JavaScript. No se inventan opiniones ni personas: los contenidos nuevos comienzan vacíos. Se pueden guardar borradores incompletos; para publicar deben completarse o vaciarse sus elementos y existir al menos uno válido por bloque activo.

Los selectores de imágenes y la subida se comparten con la biblioteca existente. En **Usarla como** se puede elegir imagen principal, logotipo o una tarjeta de Proyectos/Equipo. Las imágenes deben ser locales, válidas y de hasta 5 MB; necesitan descripción. Se conservan Uploader, UploadGuard y el antivirus global. No se añade un almacén de medios ni se admiten URLs externas para estos campos.

Galería selecciona un **carrusel existente** de Gallery & Motion FX y conserva su activación y licencia. Utiliza el código corto y los recursos externos propios del motor nativo, compatibles con la política de scripts restringida. Otros diseños clásicos de galería se siguen gestionando en su módulo; no se ofrecen dentro de este bloque. Cuando Gallery no está autorizado o activo, su código corto no publica contenido ni instrucciones administrativas al visitante.

Reservas utiliza el acceso nativo de Booking & Appointments: el visitante pulsa **Consultar disponibilidad** y abre `/reservas`, con sus requisitos y validaciones actuales. No se replica el calendario ni la gestión de citas. Se necesita el módulo activo para publicar el bloque; si se desactiva después, el botón deja de ofrecer disponibilidad. Form Builder continúa disponible en Contacto.

La vista previa mantiene su aislamiento: imágenes locales permitidas, enlaces y envíos bloqueados. Los widgets de formularios, carruseles y reservas se representan mediante indicadores; su funcionamiento se comprueba en la web publicada. La composición se limita a 60.000 bytes JSON antes de añadir su huella, para conservar la compatibilidad con el historial. No hay autoguardado en esta entrega.

### Sitios con varias páginas desde 1.0.43

El selector **Estructura de tu web** conserva la portada con secciones y añade **Inicio y páginas independientes**. Cada sección activa genera una página en el almacén editorial existente, con dirección `/page/{dirección}` configurable y un enlace vinculado en Navegación. No hay tablas ni usuarios paralelos. La vista previa permite revisar Inicio, Servicios, Nosotros o Contacto sin publicar.

Guardar el borrador no crea páginas ni menús públicos. Publicar exige la contraseña del administrador completo y la revisión vigente. La portada, las páginas nuevas, sus historiales y enlaces se guardan en la misma transacción. Si una dirección corresponde a una página ajena, se cancela toda la publicación y se solicita otra dirección. No se adopta ni reemplaza ese contenido automáticamente.

Las páginas generadas comparten nombre, logotipo, diseño, colores y tipografía de la composición publicada. Utilizan los procesadores actuales de formularios, contenido protegido y presentación pública. Los enlaces de la portada siguen la dirección vigente y omiten páginas retiradas o eliminadas. La política de scripts restringida se mantiene también en estas páginas.

Cada página puede editarse en Páginas. El Estudio conserva una referencia al documento y su revisión, sin duplicar su contenido en otra base de datos. Si el documento cambia, se retira o se elimina desde Páginas, una publicación posterior del Estudio conserva esa decisión y avisa al administrador. Las páginas sin cambios independientes pueden actualizarse desde el Estudio sin duplicar documentos ni menús. Las páginas independientes editadas conservan la marca compartida mientras el modo multipágina esté publicado.

Cambiar a portada única o desactivar una sección no elimina ni retira automáticamente documentos existentes: se administran desde Páginas y Navegación. El historial de portadas recupera la composición como borrador; no restaura en lote el historial de las páginas. Cada documento utiliza EditorialHistory y su recuperación editorial habitual. Para enlazar el botón principal con una nueva página, utiliza su dirección `/page/{dirección}`.

La entrega 1.0.43 mantenía las tres secciones iniciales. La biblioteca y los selectores añadidos en 1.0.44 se describen arriba. La edición Owner conserva su entrada avanzada predeterminada y la compatibilidad de presentación compartida.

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

La vista previa usa el mismo renderizador del diseño. Está en un iframe sin privilegios, con scripts y envíos bloqueados y acceso limitado a imágenes públicas locales. La previsualización está limitada a 60 solicitudes por cuenta/minuto y la subida a 30 por cuenta/hora, además de los límites del WAF.

Desde 1.0.46, el recorrido guiado autoguarda el borrador tras tres segundos sin editar. Puede pausarse con «Autoguardar mi borrador». Usa el mismo guardado transaccional, permisos, CSRF, validación y revisión vigente; está limitado a 20 guardados por cuenta/minuto. No crea páginas, versiones publicadas ni cambios de portada. La publicación sigue necesitando una acción explícita y contraseña administrativa.

Solo hay una petición de guardado en curso por pestaña. Los cambios realizados mientras se guarda permanecen pendientes para el siguiente envío; la confirmación devuelve la revisión de esa escritura, calculada dentro del bloqueo. Guardar o publicar manualmente espera la confirmación pendiente. Un conflicto HTTP 409 pausa el autoguardado y permite abrir la versión guardada en otra pestaña, conservando los textos en pantalla. No se fusionan ni sobrescriben silenciosamente cambios ajenos. Un error de validación, sesión o red también pausa el autoguardado: corrige la causa y reanúdalo o guarda manualmente. El navegador avisa al salir con cambios sin confirmar. No se almacenan borradores en localStorage ni se intenta guardar al cerrar la pestaña.

Un borrador avanzado no puede sustituirse por autoguardado, incluso si se envía la casilla de reemplazo. Primero requiere confirmación y guardado manual. Owner conserva su editor avanzado habitual.

Las capacidades de galerías, reservas, eventos y otros módulos se mantienen en sus implementaciones actuales. Esta entrega no los replica como secciones independientes ni aplica cambios al servidor de producción.
