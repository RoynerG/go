# Mercado Libre Colombia

## Activacion

1. Ejecutar `git pull` en `portales-go` e incorporar al `.env` del servidor las
   variables `MERCADOLIBRE_*` de `.env.example`. No reemplazar las credenciales
   existentes de los otros portales.
2. En la aplicacion de Mercado Libre agregar este Redirect URI exacto:
   `https://gocartagenarealestate.com/portales-go/public/panel/mercadolibre/callback`.
   Se puede conservar el URI del panel anterior si todavia se utiliza; esta
   integracion utiliza el nuevo. No modifica los redirects de WordPress.
3. Activar Authorization Code, Refresh Token y PKCE (S256). Para esta integracion
   habilitar Mercado Libre / VIS, Usuarios y Publicacion y sincronizacion con
   lectura y escritura. No necesita Client Credentials, ventas, envios ni mensajes.
4. Completar `MERCADOLIBRE_CLIENT_ID`, `MERCADOLIBRE_CLIENT_SECRET`, el redirect,
   nombre, correo, telefono y WhatsApp. Los telefonos deben tener los 10 digitos
   nacionales colombianos; tambien se acepta el prefijo +57.
5. Generar `MERCADOLIBRE_TOKEN_KEY` una sola vez con PHP:

   ```bash
   php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
   ```

   Guardar ese valor en `.env` y conservarlo. Cifra los access/refresh tokens en
   la base de datos. No se muestran en el panel ni se guardan en Git o logs.
6. Abrir Panel de propiedades, seleccionar Mercado Libre y pulsar Conectar
   cuenta. Autorizar con el administrador de la cuenta colombiana.
7. Consultar cupos en el panel. Revisar el paquete activo real antes de habilitar
   `MERCADOLIBRE_ENABLED=true`. La primera ejecucion encolara los inmuebles
   disponibles. Se puede ejecutar primero el modo de inspeccion:

   ```bash
   php cron/mercadolibre-sync.php --dry-run
   ```

En **Conexiones**, el diagnostico enumera los nombres de las variables
faltantes o invalidas, nunca sus valores. Client ID y Client Secret no bastan:
tambien se necesitan el Redirect URI y la clave TOKEN_KEY de 32 bytes.
Despues se autoriza la cuenta con **Conectar cuenta**. La clave TOKEN_KEY es
propia de esta instalacion, no se obtiene de Mercado Libre ni se sustituye por
el Client Secret.

**Operaciones / Cola actual** muestra tareas pendientes, en proceso y fallidas por
inmueble y portal; se consulta de nuevo cada 15 segundos sin perder sus filtros.
**Operaciones / Historial** conserva resultados ya registrados. La ultima
confirmacion de un anuncio no demuestra por si sola que el cron siga programado
en el hosting. Los numeros de publicaciones son los estados registrados en la
integracion, no una consulta en tiempo real al inventario de cada portal.

El modo de inspeccion muestra cuantos se publicarian, actualizarian o pausarian.
No llama a Mercado Libre ni modifica anuncios o colas; crea las tablas de soporte
si todavia no existen, igual que el panel.

## Cron de Hostinger

Cada minuto (`* * * * *`), usar una de estas opciones:

```bash
/usr/bin/php /home/u427850203/domains/gocartagenarealestate.com/public_html/portales-go/cron/mercadolibre-sync.php
```

O mantener `cron/portales-sync.php`, que ahora incluye Mercado Libre cuando esta
habilitado. No hace falta programar ambos. Tambien existe
`POST /cron/mercadolibre-sync` con el header `X-Api-Key: API_SHARED_SECRET`.

El worker tiene un bloqueo de base de datos: dos cron simultaneos no procesan el
mismo lote. El refresh token tambien se renueva bajo bloqueo porque es de un uso.

## Comportamiento

- Disponible y sin anuncio: publicar, enviando fotos, contacto y atributos.
- Datos modificados: actualizar solo si cambia el contenido relevante. Una
  actualizacion del estado de otro portal no vuelve a publicar el inmueble.
- No disponible o registro fuente retirado: pausar el anuncio. Un estado
  desconocido no se considera publicable.
- Disponible nuevamente: actualizar datos y reactivar el anuncio pausado.
- Despublicar manualmente: mantener pausado aunque el inmueble siga disponible.
  Publicar manualmente vuelve a habilitar el seguimiento automatico.
- Eliminar definitivamente: cerrar y eliminar en Mercado Libre, con confirmacion
  en el panel. El cron conserva esta decision y no lo vuelve a publicar.
- Un anuncio finalizado no se reactiva ni se recrea automaticamente. En la ficha
  aparece **Republicar**: crea un aviso nuevo (usa un cupo del paquete) y deja de
  lado el finalizado con el mismo codigo. Pausar no libera cupo del paquete.
- La descripcion se envia en texto plano: se quitan emojis, vinetas y simbolos
  que Mercado Libre rechaza.
- Si el barrio no coincide exacto, se acepta el unico barrio oficial de la ciudad
  que lo contenga (ej. "Corregimiento Manzanillo del Mar"); si hay varios o
  ninguno, se pide el cruce en `app_barrios_catalog`.

El estado publicado se confirma consultando el item remoto, no solo por el envio
de la solicitud. Los errores se muestran por inmueble en Operaciones, separados
de la cola y del historial. El panel refresca sus estados cada 15 segundos.
Hay hasta cinco intentos con espera progresiva; una accion manual permite
reintentar. Una creacion de resultado incierto se busca por codigo antes de
continuar y nunca se repite ciegamente.

`not_yet_active` y `paused` con `picture_download_pending` son espera de
activacion, no confirmacion de publicado ni error definitivo. Se consulta otra
vez despues de dos minutos, sin consumir los intentos de error. Un hash separado
registra los datos ya aceptados para no reenviar las mismas fotos al confirmar.
Una modificacion real o una actualizacion manual permite enviar datos nuevos.
`under_review` sigue mostrandose como un problema que requiere revisar la
moderacion. Ver [moderaciones con pausado](https://developers.mercadolibre.com.co/es_ar/moderaciones-con-pausado).

## Paquete mixto

El usuario reporto un plan de 150 inmuebles: 105 Plata, 30 Oro y 15 Acelerador Plus,
vigente del 21/08/2026 al 19/11/2026. Estos datos no reemplazan la respuesta de la
API: se consultan paquetes inmobiliarios activos y `listing_details` para conocer
el `listing_type_id` y los cupos disponibles. No se asume que un nombre comercial
como Acelerador Plus equivale a un tipo especifico.

Los anuncios nuevos usan primero `silver`, luego `gold` y luego `gold_premium`,
solo si la API devuelve cupo para ese tipo. Las actualizaciones conservan el
tipo del anuncio existente. No se contratan paquetes ni se hacen upgrades.
Cuando se agotan los cupos, las publicaciones esperan 15 minutos antes de volver
a comprobar; la falta de cupo no consume los cinco intentos de error.

## Homologacion

La integracion recorre las categorias oficiales MCO por tipo de inmueble y
venta/arriendo, consulta atributos y utiliza ubicaciones de `classified_locations`.
Las coincidencias deben ser exactas; no se inventan barrios o categorias.
Si falta un cruce, se muestra el nombre faltante en el error del inmueble.

La fuente principal de homologacion de barrios es `app_barrios_catalog`.
El importador `tools/import-barrios.php --apply` crea/actualiza las columnas
`mercadolibre_state_id`, `mercadolibre_city_id`,
`mercadolibre_neighborhood_id` y `mercadolibre_neighborhood_name`, y siembra
cruces conocidos de Cartagena como Bocagrande, Castillogrande, Manga, Centro,
Chambacu, Cabrero, La Boquilla, Morros, Zona norte y Cielo mar.

Tambien se pueden configurar excepciones como JSON en `.env`; esto queda como
respaldo cuando todavia no existe el cruce en la tabla:

```dotenv
MERCADOLIBRE_CATEGORY_MAP={"apartamento:sale":"ID_MCO_REAL","apartamento:rent":"ID_MCO_REAL"}
MERCADOLIBRE_LOCATION_MAP={"morros":"ID_BARRIO_REAL_DE_ZONA_NORTE"}
```

Los IDs del ejemplo son marcadores, no valores para copiar a produccion. Verificar
los IDs en la API de Mercado Libre. Un ID de Finca Raiz no sirve aqui. Morros,
Zona norte y Cielo mar se homologan en la tabla al barrio oficial
`Corregimiento La Boquilla` para Cartagena.
No se deduce el numero de ambientes a partir de habitaciones; los atributos
obligatorios sin un campo fuente generan un error para completar los datos.
El payload de WordPress puede incluir `ambientes` (o `rooms`) y un objeto
`mercadolibre_attributes` con valores por ID, por ejemplo `{"ROOMS":3}`.
Solo se envian los IDs que existan en el catalogo de atributos de esa categoria.

## Verificacion sin publicar

```bash
php tests/mercadolibre.php
php cron/mercadolibre-sync.php --dry-run
```

La prueba final real requiere credenciales, autorizacion y un inmueble con todos
los datos homologados. Tras conectar, probar un anuncio desde el panel y comprobar
sus fotos, ubicacion y estado en Mercado Libre antes de ejecutar el lote completo.

Documentacion consultada:

- https://developers.mercadolibre.com.co/es_ar/autenticacion-y-autorizacion
- https://developers.mercadolibre.com.co/es_ar/publica-inmueble
- https://developers.mercadolibre.com.co/es_ar/actualiza-tus-publicaciones
- https://developers.mercadolibre.com.co/es_ar/categorias-inmuebles
- https://developers.mercadolibre.com.co/es_ar/localizar-inmuebles
- https://developers.mercadolibre.com.co/es_ar/gestionar-paquetes-de-inmuebles
# Operaciones y antiguedad

El menu tiene tres destinos: Propiedades, Operaciones y Conexiones. En
`/panel/operaciones`, Cola actual, Errores pendientes e Historial comparten
filtros de portal, inmueble, accion y estado. Los filtros y la paginacion de
20 filas se aplican en SQL sobre todos los registros, no sobre una muestra
reciente. La vista se actualiza cada 15 segundos sin perder los filtros.
Las rutas anteriores de cola, estados y logs siguen abriendo el destino
correspondiente de Operaciones.

Conectar OAuth no activa la sincronizacion: se requiere
`MERCADOLIBRE_ENABLED=true`. Los datos de contacto faltantes se muestran
en Conexiones y bloquean publicar/actualizar sin consumir los intentos
de cada inmueble. Las despublicaciones no dependen del contacto comercial.

`PROPERTY_AGE` se obtiene de `edad_inmueble`/`antiguedad` del payload de
origen o del ano de construccion. Cuando faltan, se usa la antiguedad
individual guardada desde **Gestionar Mercado Libre**, o el valor
`MERCADOLIBRE_DEFAULT_PROPERTY_AGE` (8 anos por decision del negocio).
Configurar esta variable vacia deshabilita el provisional global.
El dato real del origen siempre tiene prioridad. Guardar una edad individual
solo actualiza la cola: no publica inmediatamente ni borra una pausa manual.

La conversion respeta el tipo y la unidad que devuelve el catalogo de
[categorias y atributos de Mercado Libre](https://developers.mercadolibre.com.co/en_us/introduction-products/categories-and-attributes).
Las descripciones se envian en el endpoint separado de Mercado Libre despues
de crear el anuncio. Si la descripcion de origen esta vacia o viene pobre, el
payload agrega una ficha textual con barrio, ciudad, habitaciones, banos,
parqueaderos, areas, estrato y caracteristicas, sin telefonos, correos,
redes ni direccion exacta.
No se inventan equivalencias geograficas: los barrios sin coincidencia
exacta requieren un cruce en `app_barrios_catalog` o, temporalmente,
`MERCADOLIBRE_LOCATION_MAP` con un ID valido de la ciudad. Cambiar el cruce
de la tabla entra en el `fingerprint`, por lo que el cron puede reencolar el
inmueble sin editarlo manualmente.
