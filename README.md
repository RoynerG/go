# Portales Go

Panel para publicar y controlar los inmuebles de Go Cartagena en Proppit, Finca Raiz y Mercado Libre.
WordPress sigue siendo la fuente de la web: el panel crea, edita y despublica inmuebles **en WordPress**
(a traves del plugin Portales Go Sync v2) y luego los sincroniza con los portales.

## Que hace el panel

- **Inmuebles**: listado con filtros por portal y estado, ficha con la gestion de cada portal.
- **Nuevo / Editar inmueble**: mismo contenido que los formularios JetFormBuilder (datos, caracteristicas,
  propietario, consultor y hasta 20 fotos de 3 MB). Las fotos se suben una a una al elegirlas.
- **Despublicar / Publicar de nuevo**: marca el inmueble como No disponible (con razon) en la web y lo retira de los portales.
- **Por portal**: publicar, actualizar, despublicar, destacar/exclusivo (Proppit) y "Volver a automatico".
  Una decision tomada en el panel queda **fijada**: el cron y los guardados desde WordPress la respetan.
- **Cupos y portales**: cupo de Finca Raiz (contratado, en uso, fijados, activos reales), destacados de Proppit
  y cupos reales del paquete de Mercado Libre. Desde ahi se activa o desactiva que inmuebles ocupan el cupo.
- **Operaciones**: cola, errores e historial de todos los portales, en vivo.
- **Usuarios** (solo administradores): crear usuarios con rol Administrador o Asesor, desactivarlos y
  cambiar contrasenas. El login se bloquea 15 minutos tras 5 intentos fallidos.

| Rol | Inmuebles y portales | Cupos y operaciones | Conexiones | Usuarios |
|---|---|---|---|---|
| Asesor | Si | Si | No | No |
| Administrador | Si | Si | Si | Si |

Los usuarios que ya existian quedan como Administrador.

## Puesta en marcha (produccion)

1. **Panel**: `git pull` en `portales-go` y agrega al `.env` del servidor:

   ```dotenv
   WP_API_URL=https://gocartagenarealestate.com/wp-json/portales-go/v1
   ```

   `API_SHARED_SECRET` debe tener al menos 20 caracteres y ser el mismo valor que `PG_MVC_SECRET` en WordPress.

2. **WordPress**: reemplaza el codigo anterior de "Portales Go Sync" por `wordpress/portales-go-sync.php`
   (plugin o snippet). No dejes la version anterior activa a la vez. Define el secreto en `wp-config.php`,
   **no** dentro del plugin:

   ```php
   define('PG_MVC_URL', 'https://gocartagenarealestate.com/portales-go/public');
   define('PG_MVC_SECRET', 'mismo-valor-que-API_SHARED_SECRET');
   ```

   El plugin usa los IDs de JetEngine de los formularios actuales (glosarios 43 y 44, consultas 26 y 27,
   relaciones 32 y 31). Si alguno cambia, se pueden redefinir con las constantes `PG_GLOSSARY_*`,
   `PG_QUERY_*` y `PG_RELATION_*` en `wp-config.php`.

3. Abre **Conexiones** en el panel: WordPress debe aparecer conectado. Luego revisa **Cupos y portales**:
   si hay mas inmuebles marcados para Finca Raiz que el cupo, desactiva los que sobran.

Los formularios JetFormBuilder siguen funcionando igual; el panel es una forma adicional (y completa) de gestionar.

## Cron

Cada minuto en Hostinger (incluye Mercado Libre si esta habilitado):

```bash
/usr/bin/php /home/u427850203/domains/gocartagenarealestate.com/public_html/portales-go/cron/portales-sync.php
```

Tambien existen `cron/proppit-sync.php`, `cron/fincaraiz-sync.php` y `cron/mercadolibre-sync.php`.
Para OAuth, paquetes y homologacion de Mercado Libre consulta [la guia de Mercado Libre](docs/mercadolibre.md).

Reencolar fotos de Finca Raiz:

```bash
/usr/bin/php /home/u427850203/domains/gocartagenarealestate.com/public_html/portales-go/tools/queue-fincaraiz-photo-refresh.php 250
```

## Desarrollo local

No uses el `.env` de produccion en local. El panel puede cargar otro archivo con `PORTALES_ENV_FILE`:

1. Inicia MySQL de XAMPP y crea la base `portales_go_dev` con `database/dev-schema.sql`.
2. Crea `.env.dev` (no se sube a Git) apuntando a `127.0.0.1` y `portales_go_dev`, sin credenciales reales,
   con `WP_API_URL=http://127.0.0.1:8098/wp-json/portales-go/v1` y `API_SHARED_SECRET=dev-shared-secret-local`.
3. Datos de prueba: `PORTALES_ENV_FILE=.env.dev php tools/dev/seed.php`
4. Panel: `php tools/dev/serve.php` (http://127.0.0.1:8099) y simulador de WordPress:
   `php tools/dev/serve.php wp-mock` (http://127.0.0.1:8098).

## Pruebas

```bash
php tests/mercadolibre.php
# Con una base local vacia llamada portales_ml_test:
ML_TEST_DSN='mysql:host=127.0.0.1;port=3306;dbname=portales_ml_test' php tests/mercadolibre.php --database
ML_TEST_DSN='mysql:host=127.0.0.1;port=3306;dbname=portales_ml_test' php tests/operations.php
ML_TEST_DSN='mysql:host=127.0.0.1;port=3306;dbname=portales_ml_test' php tests/portales.php
ML_TEST_DSN='mysql:host=127.0.0.1;port=3306;dbname=portales_ml_test' php tests/users.php
```
