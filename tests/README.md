# Pruebas de GoldenSiteCMS Comercial

`tests/suites.php` es el registro compartido por el ejecutor local y GitHub Actions. Se reutilizan el instalador, las rutas y las pruebas nativas; no se conecta una instalación existente.

## Ejecución

Utiliza PHP compatible con `composer.json`, las dependencias instaladas y MariaDB en `127.0.0.1`. Consulta los grupos con:

```sh
php tests/integration.php --list
php tests/integration.php --suite=marketplace --package=/ruta/copia-comercial-de-ensayo.zip --port=18275
```

La conexión de administración de MariaDB se configura mediante `DB_HOST`, `DB_PORT`, `DB_USER` y `DB_PASS` en el entorno local. No guardes contraseñas en este archivo ni en Git. El ejecutor crea un nombre aleatorio con prefijo `goldensite_test_` y elimina solamente esa base al terminar, incluso si una comprobación falla. Cada ejecución simultánea necesita un puerto HTTP distinto.

La copia de ensayo debe contener los archivos actuales de Comercial y sus dependencias, sin `.env`, claves privadas, archivos de Owner o datos de una instalación. GitHub la prepara temporalmente desde el commit y Composer; no es un paquete firmado de distribución. Si se ensaya Marketplace con un instalador de dependencias anteriores, `GOLDENSITE_TEST_COMPOSER` permite indicar el ejecutable PHP de Composer.

La suite de integridad vuelve a firmar exclusivamente la referencia de su instalación temporal con una identidad efímera, conservando la verificación de alteraciones, archivos ausentes y firmas inválidas. No utiliza la clave oficial. Las pruebas de licencias también generan identidades temporales, nunca válidas para instalaciones reales.

Los directorios `storage/install-test-*` conservan evidencias locales de fallos y pueden incluir cuentas y claves sintéticas de ensayo. No se deben publicar ni reutilizar como instalaciones de producción.

## Alcance

Las operaciones financieras se simulan sin transferir dinero. Un resultado correcto no certifica cobros reales, desafíos bancarios externos, entrega en buzones externos, restauración en otro proveedor ni conectividad con un IdP o bucket real. Esas comprobaciones requieren configuración y cuentas de ensayo propias.

Las comprobaciones de exclusión Comercial verifican que no se distribuyan el panel Owner ni sus herramientas o claves. Sus referencias negativas en las pruebas no implementan funciones Owner.
