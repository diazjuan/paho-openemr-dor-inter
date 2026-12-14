# Manual de usuario e instalación: PAIO Interoperabilidad DOR

Módulo de OpenEMR (PAIO) para conectar un establecimiento de salud con la plataforma nacional de
interoperabilidad de República Dominicana: OpenHIM, Índice Maestro de Pacientes (MPI) y
repositorios de documentos IPS y de laboratorio.

Versión del módulo: 0.1.8. Guía FHIR de República Dominicana 0.2.2. OpenEMR 8.3.0.

Este manual reúne en un solo documento las secciones escritas durante el desarrollo de cada
función. Todos los datos de las capturas son datos de prueba de la plataforma de la Conectatón:
no corresponden a personas reales. Las credenciales no aparecen en ninguna captura: el campo
`client_id` se muestra con el valor de ejemplo `id-de-ejemplo`.

# 1. Introducción

## 1.1 Para quién es este manual

- **Administradores de PAIO** de cada establecimiento (staging, hospital1, hospital2 y hospital3):
  instalación, configuración, profesionales y códigos ATC (capítulos 3 a 7).
- **Médicos y personal clínico**: búsqueda de pacientes en el MPI, documentos de la red y
  publicación del resumen del paciente (capítulos 8 a 19).
- **Equipo de soporte**: recorrido completo, solución de problemas por código HTTP y glosario
  (capítulos 20 a 22).

## 1.2 Qué hace el módulo

El módulo agrega a OpenEMR una sola entrada de menú, **PAIO Interoperabilidad DOR**, con estas
funciones:

1. **Buscar paciente (MPI)**: busca al paciente en el MPI nacional por cédula o por nombre, fecha
   de nacimiento y otros filtros; **Importar** crea la historia clínica con los datos del MPI;
   **Abrir** muestra la historia existente y compara sus datos con el MPI.
2. **Documentos en la red**: lista los resúmenes del paciente (IPS) y los informes de laboratorio
   (LAB) publicados en la red para el paciente, los muestra en forma legible, los adjunta a la
   historia e importa elementos de un IPS después de revisarlos.
3. **Publicar IPS**: arma el resumen del paciente desde la historia clínica con los perfiles
   nacionales, lo muestra, lo valida y lo publica en el repositorio nacional.
4. **Configuración**, **Profesionales** y **Mapeo ATC**: ajustes de cada establecimiento, datos
   que la guía exige de cada profesional y códigos ATC de los medicamentos.

Las atenciones, problemas, alergias, medicamentos, recetas y documentos se registran en las
pantallas habituales de OpenEMR. El módulo no cambia ningún archivo de OpenEMR.

## 1.3 Convenciones

- Los nombres de pantallas, botones y campos se escriben en **negrita**, tal como aparecen en
  PAIO.
- Los nombres de ajustes de Configuración se escriben entre comillas: «URL base».
- Las rutas, códigos y valores técnicos se escriben en `letra de código`.
- `{URL base}`, `{cédula}` y otros textos entre llaves se reemplazan por el valor real.

# 2. Propósito y arquitectura

## 2.1 Propósito

La Primera Conectatón Nacional de Salud Digital de República Dominicana prueba que los sistemas
de los establecimientos de salud intercambian documentos clínicos a través de la plataforma
nacional de interoperabilidad. PAIO participa como establecimiento de salud en el Track 1 de la
guía nacional:

- **Productor y consumidor de IPS**: publica el resumen del paciente y lee los IPS publicados por
  otros establecimientos.
- **Consumidor de LAB**: lee los informes de laboratorio publicados por los laboratorios.

Todo valor que la guía deja abierto es un ajuste de Configuración con el valor de la guía por
defecto. Así el mismo módulo se instala en cada hospital, y más adelante en otros países, sin
cambiar el código.

## 2.2 Componentes

```
OpenEMR 8.3.0 (PAIO)
  módulo paho-openemr-dor-inter
    páginas del módulo  ->  servicios  ->  cliente HTTP único
                                              |
                  ajuste «URL base»: proxy Gazelle (https://gazelle.racsel.org:11001),
                                     delante de OpenHIM
                                              v
  OpenHIM -> /auth/token (token), /fhir (MPI), /transaction (ITI-65),
             /DocumentReference (ITI-67), /documents/{id} (ITI-68)
```

- **Páginas del módulo**: Inicio, Buscar paciente (MPI), Documentos en la red, Ver documento,
  Importar elementos, Publicar IPS, Configuración, Profesionales y Mapeo ATC.
- **Servicios**: búsqueda e importación de pacientes, comparación de datos, búsqueda y
  recuperación de documentos, armado, validación y publicación del IPS, importación de
  elementos, profesionales, códigos ATC, ajustes y auditoría.
- **Cliente HTTP único**: es la única pieza que arma direcciones de la plataforma. Usa la URL base,
  las rutas, la verificación TLS y los tiempos máximos de Configuración; pide el token y lo envía en
  cada consulta.
- **Plataforma nacional**: OpenHIM como bus de servicios, el MPI (servidor FHIR), el mediador de
  documentos, el registro de índices (DocumentReference) y los repositorios de documentos por tipo.

## 2.3 Flujos

| Flujo | Quién | Transacciones |
| --- | --- | --- |
| Configurar el establecimiento y probar la conexión | Administrador | token y consulta al MPI |
| Buscar, importar y abrir un paciente; comparar sus datos | Profesional | MPI: búsqueda, lectura y `$match` |
| Ver los documentos del paciente en la red, adjuntarlos e importar elementos | Profesional | ITI-67 e ITI-68 |
| Registrar la atención | Profesional | pantallas habituales de OpenEMR |
| Publicar el resumen del paciente (IPS) y verificarlo | Profesional | ITI-65, luego ITI-67 e ITI-68 |

## 2.4 Permisos

El módulo usa los permisos de OpenEMR. Cada página los comprueba al abrirse.

| Función | Permiso de OpenEMR |
| --- | --- |
| Entrada de menú, Inicio, Buscar paciente, Importar, Abrir y comparar datos | `patients/demo` (datos demográficos de pacientes) |
| Documentos en la red, Ver documento, Adjuntar a la historia, Importar elementos, Publicar IPS | `patients/med` (historia médica) |
| Configuración, Probar conexión, Profesionales, Mapeo ATC | `admin/super` (administrador) |

Cada usuario ve en Inicio solo las tarjetas que su perfil permite.

## 2.5 Seguridad

- La clave `client_secret` se guarda cifrada con el cifrado de OpenEMR y nunca se vuelve a
  mostrar.
- El token de acceso dura como máximo 15 minutos (900 segundos), se guarda solo en la sesión del
  servidor y nunca en la base de datos, en los registros ni en la auditoría. Ante un HTTP 401 el
  módulo pide un token nuevo una vez y repite la consulta.
- Cada formulario que guarda o envía datos lleva el token CSRF de OpenEMR.
- Los documentos recibidos de otras instituciones se tratan como contenido no confiable: se
  muestran como texto y los PDF se entregan como archivos PDF, nunca como página web.
- Las direcciones internas que devuelve la plataforma (puertos 8080 y 8083 a 8087) nunca se
  llaman: el módulo arma cada dirección con la URL base y las rutas de Configuración.
- Cada búsqueda, importación, publicación y error queda en la auditoría del módulo
  (`paio_dor_audit`) con usuario, fecha, paciente y resultado. La auditoría no guarda la cédula
  buscada, el token, la clave ni el contenido de los documentos.

## 2.6 Los cuatro identificadores de un documento

La plataforma usa cuatro identificadores distintos. El módulo los guarda por separado y nunca usa
uno en lugar de otro:

| Identificador | Qué es | Dónde lo muestra PAIO |
| --- | --- | --- |
| ID MPI | `Patient.id` del paciente en el MPI | Buscar paciente, columna ID MPI |
| ID de índice | `DocumentReference.id` en el registro de índices | Resultado de la publicación, historial, Ver documento |
| ID del Bundle | `Bundle.id` del documento en el repositorio | Resultado de la publicación, Ver documento |
| ID de recuperación (documentId) | Identificador del mediador para descargar el documento (ITI-68), tomado de `content.attachment.url` | Ver documento; en la publicación, después de **Verificar** |

La clave para buscar los documentos de un paciente es su **cédula** con su sistema, no el ID MPI.

## 2.7 Datos que guarda el módulo

El módulo guarda sus datos en tablas propias con el prefijo `paio_dor_` y en la tabla de globales
de OpenEMR (ajustes). No modifica tablas de OpenEMR salvo a través de sus servicios habituales
(pacientes, documentos, problemas, alergias y medicamentos).

| Tabla | Contenido |
| --- | --- |
| `paio_dor_patient_link` | Enlace de cada historia con el MPI: cédula con su sistema y tipo, ID MPI, segundo apellido, fechas de importación y de comparación. |
| `paio_dor_practitioner` | Perfil de cada profesional: tipo y número de identificador, especialidad, segundo apellido. |
| `paio_dor_atc_map` | Mapeo de nombre de medicamento a código ATC. |
| `paio_dor_document_seen` | Primera vez que cada documento de la red se listó para un paciente. |
| `paio_dor_care_start` | Hora del último **Abrir** de cada paciente (inicio de la atención). |
| `paio_dor_attachment` | Documentos de la red adjuntados a la historia, uno por paciente, documento y clase de archivo. |
| `paio_dor_import_item` | Elementos importados de un IPS recibido. |
| `paio_dor_publication` | Cada intento de publicación con su estado, código HTTP y los cuatro identificadores. |
| `paio_dor_audit` | Auditoría del módulo. |
| `paio_dor_translation` | Textos en español del módulo. |

Las tablas no se borran al desactivar, anular el registro o reinstalar el módulo.

# 3. Requisitos

- OpenEMR 8.3.0 instalado y funcionando, con PHP 8.5 y la extensión curl (incluida en la imagen
  oficial `openemr/openemr:8.3.0`), y MariaDB 11.8.
- Un usuario administrador (permiso `admin/super`) para instalar y configurar.
- Idioma por defecto Español (Latinoamérica): **Administrativo > Config > Lugar > Idioma por
  defecto**. Así lo tiene cada instancia de PAIO.
- Credenciales de la plataforma nacional para este establecimiento: `client_id` y
  `client_secret`. Las entregan los organizadores; cada establecimiento tiene las suyas.
- Códigos del establecimiento entregados por los organizadores: valor del identificador de la
  organización y valor del emisor (sourceId).
- Acceso de red desde el servidor de OpenEMR hasta la URL base de la plataforma (proxy Gazelle,
  `https://gazelle.racsel.org:11001`).
- `git` en el servidor, o una copia de la carpeta del módulo.
- Para publicar: cada profesional que firma documentos debe tener nombre y apellido en su usuario
  de OpenEMR y su identificador en **Profesionales** (capítulo 6).

# 4. Instalación y réplica en hospital1, hospital2 y hospital3

Este capítulo explica cómo instalar el módulo en un OpenEMR 8.3.0 recién creado y cómo repetir
la instalación en cada establecimiento (`hospital1`, `hospital2`, `hospital3`). Todos los pasos se
probaron el 8 de diciembre de 2026 en una instancia limpia, separada de la instancia de
desarrollo: OpenEMR 8.3.0 y MariaDB 11.8, con sus propios puertos y volúmenes. Las capturas son
de esa instancia.

No se modifica ningún archivo de OpenEMR. No se ejecuta SQL a mano: el módulo crea sus tablas y
datos al instalarlo desde **Manejar módulos**.

## 4.1 Lo que cambia en cada establecimiento

Nada propio de un establecimiento está escrito en el código. Cada instancia guarda sus valores en
la Configuración del módulo (base de datos de esa instancia).

| Dato | Dónde se indica | hospital1 | hospital2 | hospital3 |
| --- | --- | --- | --- | --- |
| URL de OpenEMR | servidor web de la instancia | `hospital1.telehealth-paho.org` | `hospital2.telehealth-paho.org` | `hospital3.telehealth-paho.org` |
| URL base de la plataforma | Configuración > Conexión > URL base | proxy Gazelle `https://gazelle.racsel.org:11001` | igual | igual |
| `client_id` y `client_secret` | Configuración > Conexión | los del hospital1 | los del hospital2 | los del hospital3 |
| Valor del identificador de la organización | Configuración > Institución | código del hospital1 | código del hospital2 | código del hospital3 |
| Valor del emisor (sourceId) | Configuración > Institución | código del hospital1 | código del hospital2 | código del hospital3 |
| Nombre del centro en OpenEMR (nombre del establecimiento en Inicio y en los documentos) | Administrativo > Clínica > Centros | nombre del hospital1 | nombre del hospital2 | nombre del hospital3 |
| Datos de cada profesional | Profesionales (capítulo 6) | médicos del hospital1 | médicos del hospital2 | médicos del hospital3 |

Las credenciales las entregan los organizadores, una pareja por establecimiento. No las copie de
otra instancia, no las escriba en archivos del repositorio ni en documentos y no las envíe por
correo sin cifrar. El `client_secret` se guarda cifrado en la base de datos y la pantalla nunca lo
muestra.

## 4.2 Requisitos

Los requisitos de la instancia están en el capítulo 3: OpenEMR 8.3.0 con un usuario
administrador, idioma por defecto Español (Latinoamérica), credenciales y códigos del
establecimiento, acceso de red a la URL base y `git` o una copia de la carpeta del módulo.

## 4.3 Copiar el módulo

En el servidor, dentro de la carpeta `interface/modules/custom_modules/` de OpenEMR (en Docker,
la carpeta del servidor montada en esa ruta):

```
cd <carpeta custom_modules>
git clone --branch main <URL del repositorio paho-openemr-dor-inter> paho-openemr-dor-inter
```

El nombre de la carpeta puede ser otro: el módulo calcula sus rutas a partir de la carpeta en la
que está.

## 4.4 Registrar, instalar y activar

Entre en **Módulos > Manejar módulos** con un usuario administrador.

1. **Registrar.** OpenEMR 8.3.0 registra solo los módulos nuevos al abrir esta página. El módulo
   aparece como **PAIO Interoperabilidad DOR** con estado **Registrado** y el botón **Instalar**.

   ![Módulo registrado](img/16-instalacion/01-registrado.png)

2. **Instalar.** Pulse **Instalar** y espere el mensaje «Exito». El estado pasa a **Inactivo**, la
   columna Release muestra la versión del módulo y aparece el botón **Habilitar**.

   ![Módulo instalado, inactivo](img/16-instalacion/02-instalado.png)

3. **Activar.** Pulse **Habilitar**. El estado pasa a **Activo**, aparece el botón **Disable** y el
   engranaje de la columna Configuración, que abre la Configuración del módulo.

   ![Módulo activo](img/16-instalacion/03-activo.png)

Recargue OpenEMR. El menú **Módulos** muestra la entrada **PAIO Interoperabilidad DOR**.

## 4.5 Qué crea la instalación

| Elemento | Resultado en la instancia limpia |
| --- | --- |
| Tablas del módulo (prefijo `paio_dor_`) | 10: `paio_dor_atc_map`, `paio_dor_attachment`, `paio_dor_audit`, `paio_dor_care_start`, `paio_dor_document_seen`, `paio_dor_import_item`, `paio_dor_patient_link`, `paio_dor_practitioner`, `paio_dor_publication`, `paio_dor_translation` |
| Tipo de código ATC | 1 fila `ATC` en `code_types` |
| Códigos ATC de la guía | 7 filas en `codes` (R03AC02, N02BE01, C09CA01, A10BA02, A07CA, L02BA01, J01CA04) |
| Mapeo nombre de medicamento a ATC | 10 filas `curated` en `paio_dor_atc_map` |
| Categoría de Documentos | 1 categoría «Red Nacional» |
| Traducciones al español | 1505 textos registrados en `paio_dor_translation` (la cantidad crece con cada versión: 1596 en la versión 0.1.7) |
| Ajustes | 62 ajustes en 9 grupos en la versión probada (66 en la versión 0.1.7, capítulo 5), todos con el valor por defecto de la guía |
| Datos de prueba de Profesionales | solo para los usuarios `opsdoc01` a `opsdoc10` que existan en la instancia; en una instancia sin esos usuarios no se crea ninguna fila |

Los valores por defecto de los ajustes están en el módulo, no en la base de datos. Una instancia
nueva funciona con ellos hasta que el administrador guarda la Configuración; desde ese momento
los valores guardados son los de esa instancia.

## 4.6 Primera Configuración

Abra la Configuración con el engranaje de Manejar módulos o con la tarjeta **Configuración** de
Inicio. La primera vez todos los campos tienen el valor por defecto.

![Configuración recién instalada](img/16-instalacion/04-configuracion-inicial.png)

Complete solo los datos del establecimiento (tabla de 4.1):

1. **Conexión**: URL base, `client_id` y `client_secret`.
2. **Institución**: Valor del identificador de la organización y Valor del emisor (sourceId). El
   nombre del establecimiento se toma del centro de OpenEMR (sección 5.6).
3. Pulse **Guardar** al final de la página. Debe aparecer «Configuración guardada.».
4. Pulse **Probar conexión** en el grupo Conexión. Con las credenciales correctas aparece
   «Conexión OK» y el tiempo de cada paso.

![Probar conexión correcta en la instancia limpia](img/16-instalacion/05-probar-conexion-ok.png)

Inicio muestra el país, el establecimiento y el indicador de conexión en verde.

![Inicio de la instancia limpia](img/16-instalacion/06-inicio.png)

Después registre los datos de cada profesional en **Profesionales** (capítulo 6) y revise los demás
grupos de la Configuración (capítulo 5) solo si el establecimiento necesita otro valor.

## 4.7 Comprobar la instalación

Esta consulta cuenta lo que crea el módulo. Ejecútela en la base de datos de OpenEMR con un
cliente de MariaDB. Solo lee datos.

```sql
SELECT 'tablas paio_dor_' AS elemento, COUNT(*) AS n FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name LIKE 'paio\_dor\_%'
UNION ALL SELECT 'tipo de código ATC', COUNT(*) FROM code_types WHERE ct_key = 'ATC'
UNION ALL SELECT 'códigos ATC', COUNT(*) FROM codes c JOIN code_types t ON t.ct_id = c.code_type WHERE t.ct_key = 'ATC'
UNION ALL SELECT 'mapeo ATC', COUNT(*) FROM paio_dor_atc_map
UNION ALL SELECT 'categoría Red Nacional', COUNT(*) FROM categories WHERE name = 'Red Nacional'
UNION ALL SELECT 'categorías en total', COUNT(*) FROM categories
UNION ALL SELECT 'profesionales', COUNT(*) FROM paio_dor_practitioner
UNION ALL SELECT 'traducciones del módulo', COUNT(*) FROM paio_dor_translation
UNION ALL SELECT 'lang_definitions', COUNT(*) FROM lang_definitions
UNION ALL SELECT 'auditoría', COUNT(*) FROM paio_dor_audit;
```

Resultados en la instancia limpia. Cada columna es el estado después del paso indicado:

| Elemento | Antes de instalar | Instalar | Habilitar | Disable | Habilitar de nuevo (2 veces) | Anular registro, Instalar y Habilitar | Acción upgrade_sql con versión nueva | Nueva aplicación automática |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| tablas `paio_dor_` | 0 | 10 | 10 | 10 | 10 | 10 | 10 | 10 |
| tipo de código ATC | 0 | 1 | 1 | 1 | 1 | 1 | 1 | 1 |
| códigos ATC | 0 | 7 | 7 | 7 | 7 | 7 | 7 | 7 |
| mapeo ATC | - | 10 | 10 | 10 | 10 | 10 | 10 | 10 |
| categoría Red Nacional | 0 | 1 | 1 | 1 | 1 | 1 | 1 | 1 |
| categorías en total | - | 35 | 35 | 35 | 35 | 35 | 35 | 35 |
| profesionales | - | 0 | 0 | 0 | 1 (*) | 1 | 1 | 1 |
| traducciones del módulo | - | 1505 | 1505 | 1505 | 1505 | 1505 | 1505 | 1505 |
| lang_definitions | - | 236185 | 236185 | 236185 | 236185 | 236185 | 236185 | 236185 |

(*) Antes de habilitar de nuevo se creó el usuario de prueba `opsdoc01`. La instalación le creó su
fila de Profesionales una sola vez; la segunda vez no cambió nada.

Cada «Habilitar», la acción upgrade_sql y la aplicación automática vuelven a ejecutar todo el SQL
del módulo. Ninguna repetición dio error ni duplicó filas. La aplicación automática ocurre al abrir
una página del módulo cuando cambiaron sus archivos de SQL o de traducciones, sin pasar por
Manejar módulos.

## 4.8 Desactivar, anular el registro, reinstalar y actualizar

- **Disable** oculta el menú y las páginas del módulo. No borra tablas, ajustes ni credenciales.
- **Anular el registro** (icono de papelera con el módulo inactivo) borra solo la fila del módulo
  en la lista de OpenEMR. Todas las tablas y la Configuración quedan intactas. Al volver a abrir
  Manejar módulos el módulo aparece otra vez como Registrado.
- **Reinstalar** (Instalar y Habilitar después de anular el registro) vuelve a usar los datos que
  ya existen. En la instancia limpia, después de reinstalar, **Probar conexión** dio «Conexión OK»
  sin volver a escribir las credenciales, e Inicio mostró el mismo establecimiento.
- **Actualizar.** Copie la versión nueva sobre la carpeta del módulo (por ejemplo `git pull`). Las
  tablas y traducciones nuevas se aplican solas al abrir la primera página del módulo. También se
  aplican con **Disable** y **Habilitar**. Manejar módulos muestra la versión nueva en la columna
  Release.
- El icono **R** que aparece con el módulo en estado Registrado no borra datos: OpenEMR 8.3.0 no
  ejecuta ninguna acción de base de datos con él y el módulo tampoco.

El módulo nunca borra sus tablas. Para quitarlo del todo, un administrador de base de datos debe
borrar las tablas `paio_dor_` y las filas `paio_dor_` de `globals` a mano, después de hacer una
copia de seguridad.

## 4.9 Permisos de la carpeta custom_modules al recrear el contenedor

Esto afecta a las instalaciones en Docker con la carpeta `custom_modules` montada desde el servidor.

**Qué pasa.** El script de arranque de la imagen `openemr/openemr` puede cambiar los permisos de los
archivos de OpenEMR a solo lectura (carpetas 500, archivos 400). Se ejecuta cada vez que el
contenedor se **crea de nuevo** (`docker compose up -d` después de cambiar la imagen o el archivo
compose, `docker compose up -d --force-recreate`, `docker compose down` y `up`). Con versiones de la
imagen que recorren todo el árbol, también cambian los archivos del módulo. Después, `git pull`
dentro del módulo falla por falta de permiso de escritura. `docker compose restart` no recrea el
contenedor y no cambia nada.

En la prueba del 8 de diciembre de 2026 con la imagen `openemr/openemr:8.3.0` publicada ese día, la
recreación no cambió los permisos del módulo. Las compilaciones anteriores de la misma etiqueta sí
lo hacían en la instancia de desarrollo. Por eso se guardan y restauran siempre.

**Antes de recrear el contenedor**, guarde los permisos actuales (en la carpeta que contiene
`custom_modules`):

```
# Linux
find custom_modules -exec stat -c '%a %n' {} + > permisos-custom_modules.txt
# macOS
find custom_modules -exec stat -f '%Lp %N' {} + > permisos-custom_modules.txt
```

**Después**, cuando OpenEMR vuelva a responder, restaure los permisos. Primero las carpetas, para
poder entrar en ellas, y luego los archivos. Ejecútelo con `bash`:

```
bash -c '
sort -k2 permisos-custom_modules.txt | while read -r modo ruta; do [ -d "$ruta" ] && chmod "$modo" "$ruta"; done
while read -r modo ruta; do [ -f "$ruta" ] && chmod "$modo" "$ruta"; done < permisos-custom_modules.txt
'
```

Compruebe que no quedan diferencias y que el repositorio del módulo no cambió:

```
# Linux; en macOS use stat -f '%Lp %N'
find custom_modules -exec stat -c '%a %n' {} + | sort > permisos-despues.txt
sort permisos-custom_modules.txt | diff - permisos-despues.txt && echo "Permisos restaurados"
git -C custom_modules/paho-openemr-dor-inter status --short
```

## 4.10 Lista de comprobación para hospital1, hospital2 y hospital3

1. Idioma por defecto Español (Latinoamérica) y nombre del centro en Administrativo > Clínica >
   Centros.
2. Copiar el módulo en `custom_modules` (4.3).
3. Manejar módulos: Registrado, **Instalar**, **Habilitar** (4.4).
4. Configuración: URL base, `client_id`, `client_secret`, Valor del identificador de la
   organización y Valor del emisor (sourceId). **Guardar** (4.6).
5. **Probar conexión**: «Conexión OK».
6. Profesionales: identificador y especialidad de cada médico que publica (capítulo 6).
7. Consulta de 4.7: 10 tablas, tipo ATC, 7 códigos, categoría Red Nacional.
8. En Docker: guardar los permisos de `custom_modules` antes de cualquier recreación del
   contenedor y restaurarlos después (4.9).

## 4.11 Cómo se hizo la prueba en una instancia limpia

Para comprobar la instalación sin tocar la instancia de desarrollo se levantó una segunda instancia
con Docker Compose:

- Nombre de proyecto propio (`dorclean`), puertos 18080 y 18443, volúmenes propios para la base de
  datos y para `sites`, misma imagen `openemr/openemr:8.3.0` y `mariadb:11.8` que la instancia de
  desarrollo.
- Contraseñas de base de datos y de administrador generadas al azar solo para esa prueba, en un
  archivo `.env` local que no forma parte del repositorio.
- `custom_modules` vacío al arrancar; después se clonó el módulo desde la rama `main` del
  repositorio.
- Credenciales de la plataforma de prueba escritas en la Configuración desde el navegador, sin
  guardarlas en ningún archivo.
- Al terminar se borraron los contenedores y los volúmenes con `docker compose -p dorclean down -v`.
  La instancia de desarrollo no se detuvo ni se modificó.

# 5. Configuración

La página **Configuración** reúne los ajustes que cada establecimiento (staging, hospital1,
hospital2 y hospital3) revisa o completa. Los valores por defecto siguen la Guía FHIR de República
Dominicana 0.2.2 y la colección Postman de los organizadores.

La página muestra solo los ajustes que un establecimiento suele cambiar. Los ajustes técnicos
(rutas de la plataforma, sistemas de identificadores, límites de los PDF, reglas de recepción,
búsqueda en el MPI, códigos ATC) siguen la guía y no se muestran: conservan su valor y funcionan
igual (sección 5.12).

Solo los administradores (`admin/super`) pueden abrirla. Se abre desde la tarjeta
**Configuración** de Inicio o desde el engranaje del módulo en **Módulos > Manejar módulos**.

![Configuración completa](img/21-configuracion/01-configuracion.png)

## 5.1 Cómo se usa

- Los botones de la parte superior llevan a cada grupo: General, Conexión, Institución, Paciente,
  Identidad del profesional, IPS (resumen del paciente) y Recepción.
- A la derecha de cada campo se ve su valor por defecto («Por Defecto»).
- Las opciones cerradas se eligen en una lista desplegable o con casillas: no se puede escribir
  un valor fuera de la lista.
- **Guardar**, abajo, guarda todos los grupos a la vez. **Cancelar** descarta los cambios.
  Guardar solo cambia los ajustes que se ven en la página.
- **Restaurar valores por defecto**, al pie de cada grupo, devuelve los ajustes visibles de ese
  grupo a los valores de la guía. Pide confirmación. Los demás grupos y los ajustes que no se
  muestran no cambian. Los cambios sin guardar de la página se pierden. La clave `client_secret`
  se conserva. Cada restauración queda en la auditoría del módulo con el usuario, el grupo y los
  ajustes que cambiaron.

![Grupo restaurado](img/21-configuracion/08-restaurado.png)

Los valores por defecto están en el módulo, no en la base de datos. Una instancia nueva funciona
con ellos hasta que el administrador guarda la Configuración; desde ese momento los valores
guardados son los de esa instancia.

## 5.2 Validación

Al guardar, cada valor visible se revisa:

| Tipo de ajuste | Regla |
| --- | --- |
| URL | Empieza por `https://` o `http://`, tiene servidor y no lleva `?` ni `#`. |
| Sistema de identificador (URI) | URL `https://` o `http://`, o `urn:oid:...`, o `urn:uuid:...`. Sin espacios. Se guarda tal cual, porque la plataforma compara el sistema letra por letra. |
| Número | Entero dentro del rango indicado en las tablas de este capítulo. |
| Lista | Uno de los valores de la lista. |
| Casillas múltiples | Al menos una marcada cuando el ajuste es obligatorio. |

Si algún valor no es válido no se guarda nada. Arriba aparece «No se guardó nada. Corrija los
campos marcados.» y cada campo con error muestra el motivo en rojo.

![Error de validación en Conexión](img/21-configuracion/06-validacion.png)

Con valores válidos aparece «Configuración guardada.» y la página muestra lo guardado.

![Configuración guardada](img/21-configuracion/07-guardado.png)

## 5.3 General

![Grupo General](img/21-configuracion/grupo-general.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Etiqueta del menú | Texto de la entrada en el menú Módulos. | PAIO Interoperabilidad DOR | Si el establecimiento quiere otro nombre en el menú. Recargue OpenEMR para verlo. |
| Conservación de la auditoría (días) | Los registros de auditoría más antiguos que este plazo se borran. 0 los conserva todos. Rango 0 a 3650. | 365 | Según la política de conservación del establecimiento. |

## 5.4 Conexión

![Grupo Conexión](img/21-configuracion/grupo-connection.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| URL base | Proxy Gazelle de la plataforma nacional, delante de OpenHIM. Es la misma para todos los hospitales. Sin barra final. | `https://gazelle.racsel.org:11001` | Solo si los organizadores cambian el proxy. |
| client_id | Identificador del establecimiento en la plataforma. | vacío | Al instalar: lo entregan los organizadores. |
| client_secret | Clave del establecimiento. Se guarda cifrada y nunca se muestra. | vacío | Al instalar o cuando los organizadores la renueven. |
| Tiempo máximo de conexión (segundos) | Espera máxima para abrir la conexión. Rango 1 a 120. | 10 | Si la red del establecimiento es lenta. |
| Tiempo máximo de respuesta (segundos) | Espera máxima para recibir la respuesta completa. Rango 1 a 600. | 30 | Si las publicaciones grandes se cortan por tiempo. |

**client_secret.** El campo siempre aparece vacío. A la derecha se indica «Configurado» o
«Sin configurar». Si lo deja en blanco al guardar, se conserva la clave guardada. Para cambiarla,
escriba la nueva. Para borrarla, marque «Borrar el valor guardado».

Las rutas de la plataforma (token, FHIR, ITI-65, ITI-67, ITI-68) y la verificación del certificado
TLS no se muestran. Siguen la colección Postman de los organizadores; el certificado del
laboratorio de prueba no es de confianza, por eso la verificación viene desactivada.

## 5.5 Probar conexión

El botón **Probar conexión** está al final del grupo Conexión. Usa los valores **guardados**:
guarde primero si cambió algo. La prueba:

1. Pide un token nuevo con `client_id` y `client_secret`.
2. Consulta el MPI con `GET {URL base}{Ruta FHIR del MPI}/Patient?_count=1`.

| Resultado | Qué significa | Qué revisar |
| --- | --- | --- |
| **Conexión OK** con los tiempos del token y de la consulta | Credenciales y red correctas. | Nada. |
| **La plataforma rechazó las credenciales (HTTP 401)** | El `client_id` o el `client_secret` no son válidos. La tabla muestra el error devuelto (por ejemplo `invalid_client`). | client_id y client_secret. |
| **La plataforma no respondió a tiempo** | El servidor no contestó dentro del tiempo máximo. | URL base, red del servidor y los tiempos máximos que indica el mensaje. |
| **No se pudo conectar con la plataforma** | El nombre o la dirección no responden. | URL base. |
| **Error del certificado TLS** | El certificado no es de confianza. | URL base; avise al responsable técnico (verificación del certificado, sección 5.12). |
| **La plataforma respondió con HTTP nnn** | La consulta FHIR falló; si el servidor envía un OperationOutcome se muestra en una tabla con gravedad, código, diagnóstico y expresión. | Avise al responsable técnico (404, ruta FHIR) o al equipo de la plataforma (5xx). |

Cada mensaje indica el paso (solicitud del token o consulta FHIR), la ruta usada y los ajustes que
conviene revisar. Cada prueba queda en la auditoría del módulo (usuario, fecha, resultado). Nunca
se registran el token ni la clave.

![Probar conexión correcta](img/21-configuracion/02-probar-conexion.png)

![Credenciales rechazadas](img/01-base/06-probar-conexion-401.png)

![Tiempo agotado](img/01-base/07-probar-conexion-tiempo-agotado.png)

## 5.6 Institución

![Grupo Institución](img/21-configuracion/grupo-institution.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Nombre del país | Se muestra en el título de Inicio. | República Dominicana | Si el módulo se usa en otro país. |
| Valor del identificador de la organización | Código de este establecimiento. | vacío | Al instalar. Obligatorio antes de publicar. Cada hospital tiene el suyo. |
| Valor del emisor (sourceId) | Código del establecimiento que envía, en cada publicación. | vacío | Al instalar. Obligatorio antes de publicar. Cada hospital tiene el suyo. |

**Nombre del establecimiento.** El módulo toma el nombre de **Administrativo > Clínica > Centros** de
OpenEMR: el centro marcado como entidad comercial principal o, si no hay, el primer centro
activo. Ese nombre aparece en el título de Inicio, como nombre de la organización en la IPS
(`Organization.name`) y en los documentos publicados. Para cambiarlo, edite el centro en
OpenEMR.

![Inicio con el nombre del centro de OpenEMR](img/21-configuracion/03-inicio.png)

![Vista previa de la IPS: Organization.name con el nombre del centro](img/21-configuracion/04-vista-previa-ips.png)

## 5.7 Paciente

![Grupo Paciente](img/21-configuracion/grupo-patient.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Tipo de identificador del paciente | Tipo según VSTipoIdentifPacDO: CED, PAS, NSS, RN, MR. Se guarda con el enlace cuando el MPI no lo envía. | Cédula (CED) | Si el establecimiento identifica a sus pacientes con otro documento. |

El sistema del identificador nacional, el campo de OpenEMR que guarda la cédula, la copia en ID
externo, la etiqueta del campo `ss` y la extensión del segundo apellido no se muestran. Sus
valores por defecto son los que se describen a continuación.

La cédula del paciente se guarda en el campo `ss` de OpenEMR. OpenEMR llama a ese campo «S.S.»
(número de seguro social). El módulo lo muestra como **Identificación nacional** en español y
**National ID** en inglés, y copia la cédula también en **Identificador externo** (`pubpid`), el
número que OpenEMR muestra junto al nombre del paciente en el encabezado de la historia.

No se cambia ningún archivo de OpenEMR. Los títulos son datos, los mismos que se editan en
**Administrativo > Formularios > Disposición** y en **Administrativo > Formularios > Listas**.

### Identificación nacional: qué cambia en la pantalla

| Pantalla | Antes | Después |
| --- | --- | --- |
| Datos demográficos (tarjeta de la historia y formulario de edición) | S.S. | Identificación nacional |
| Paciente nuevo (formulario de alta) | S.S. | Identificación nacional |
| Localizador (lista de pacientes), columna y casilla de búsqueda | Nº SS | Identificación nacional |
| Encabezado de la historia, número entre paréntesis | número de historia (pid) | cédula (ID externo) |
| Importar, confirmación | Cédula (campo S.S.) | Cédula (campos Identificación nacional e ID externo) |
| Configuración, campo de la cédula | Campo número de seguro social (ss) | Identificación nacional (ss) |

![Datos demográficos con el campo Identificación nacional](img/20-national-id/01-datos-demograficos.png)

![Formulario de edición: Identificación nacional e Identificador externo con la cédula](img/20-national-id/02-editar-datos-demograficos.png)

![Localizador: columna y búsqueda por Identificación nacional](img/20-national-id/07-localizador.png)

### Cuándo se aplica la etiqueta

- Al instalar, habilitar o actualizar el módulo.
- Solo si el título sigue siendo el de OpenEMR («S.S.» en Datos demográficos, «SSN» en el
  Localizador) o el último valor que puso el módulo. Un título que el establecimiento cambió en el
  menú Administrativo se conserva.
- Un texto distinto de «National ID» se muestra tal como se escribe, en todos los idiomas.

### Volver al título «S.S.»

Desactivar el módulo no cambia los títulos. Para volver al título de OpenEMR:

1. Pida al responsable técnico que deje vacío el ajuste **Etiqueta del campo ss en Datos
   demográficos** (no se muestra en Configuración, ver 5.12), así el módulo no lo vuelve a cambiar.
2. En **Administrativo > Formularios > Disposición**, formulario **Datos demográficos**, grupo
   **Quién**, campo `ss`: escriba `S.S.` en la etiqueta y guarde.
3. En **Administrativo > Formularios > Listas**, lista **Columnas Lista de Pacientes**, opción `ss`:
   escriba `SSN` en el título y guarde.

### Importar con la copia en ID externo

Con la copia activada, Importar guarda la cédula en **Identificación nacional** y en
**Identificador externo**. La confirmación lo indica:

![Confirmación de la importación: la cédula va a los dos campos](img/20-national-id/04-confirmar-importacion.png)

![Historia importada: cédula en el encabezado, en Identificación nacional y en Identificador externo](img/20-national-id/05-historia-importada.png)

Con la copia desactivada, Identificador externo queda con el valor que pone OpenEMR (el número de
la historia).

Una búsqueda posterior de la misma cédula muestra **Abrir** con la misma historia; no se crea
otra.

![Segunda búsqueda: Abrir la misma historia](img/20-national-id/06-resultados-abrir.png)

### Actualizar datos y la cédula

Con la copia activada, **Actualizar datos** (capítulo 11) también escribe la cédula del MPI en
Identificación nacional e Identificador externo cuando falta o es distinta. Se escribe junto con
los campos marcados; si no se marca ningún campo, no se escribe nada.

### Historias importadas antes de este cambio

Al activar la copia (o al instalar con la copia activada), el módulo copia la cédula en
Identificador externo de las historias **importadas desde el MPI** cuyo Identificador externo
todavía es el número de historia que puso OpenEMR. Un Identificador externo escrito por el
establecimiento no se cambia. Cada copia queda en la auditoría del módulo
(`national_id_apply`).

Las historias creadas a mano no se cambian solas. Para copiar la cédula en una de ellas, abra
**Datos demográficos**, pulse editar y escriba la cédula en **Identificador externo**.

### Dónde sigue apareciendo «S.S.» o «SS»

Estas pantallas de OpenEMR escriben el texto en el código, no en datos. El módulo no las cambia:

| Pantalla | Texto en español | Motivo |
| --- | --- | --- |
| Lista clásica de resultados de búsqueda de pacientes y selección de varios pacientes (`patient_select.php`, `multi_patients_finder.php`) | SS | Texto fijo en el código de OpenEMR. |
| Asociar resultados de laboratorio a un paciente (`patient_match_dialog.php`) y búsqueda de pacientes relacionados (`browse.php`) | SS | Texto fijo en el código de OpenEMR. |
| Buscar paciente desde el Calendario (cita nueva) | SS y Nº SS | Texto fijo en el código de OpenEMR. |
| Informe de la historia (Informe), datos del paciente | SS | Texto fijo en el código de OpenEMR. |
| Paciente nuevo, sección del seguro: número de seguro social del titular | S.S. | Es el seguro social del titular del seguro, no la cédula. Se deja igual. |
| Cartas al paciente, Informe de cobranzas, Pacientes sin seguro | Nº SS | Texto fijo; pantallas administrativas. |

No se cambió la traducción global de «S.S.»: la sección del seguro la usa para el seguro social
del titular. Tampoco las de «SS» y «SSN»: son traducciones de OpenEMR compartidas por muchas
pantallas y el módulo solo escribe traducciones propias («National ID»).

## 5.8 Identidad del profesional

![Grupo Identidad del profesional](img/21-configuracion/grupo-practitioner.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Sistema del identificador para cédula (CED) | `Practitioner.identifier.system` de un profesional con cédula. La guía exige sistema (CORE-004). | `https://digital.msp.gob.do/fhir/sid/cedula` | Si los organizadores publican otro sistema. |
| Sistema del identificador para pasaporte (PAS) | Igual, para pasaporte. | `https://digital.msp.gob.do/fhir/sid/pasaporte` | La guía no lo define; el valor sigue su nomenclatura. Cámbielo cuando los organizadores publiquen el oficial. |
| Sistema del identificador para exequátur (EX) | Igual, para exequátur. | `https://digital.msp.gob.do/fhir/sid/exequatur` | Igual que el anterior. |
| Especialidad por defecto | Especialidad que se envía cuando un profesional no tiene una en Profesionales. Opciones de VSEspecialidadDO: MG, MI, PED, GINOBS, CARD, ENF, FARM. | Medicina general (MG) | Si la mayoría de los profesionales del establecimiento tiene otra especialidad. |
| Autor por defecto en Publicar IPS | Autor que aparece elegido al abrir Publicar IPS. El usuario puede elegir otro en la lista. | Profesional del equipo de cuidado del paciente con perfil completo; si no hay, el usuario conectado | Si el autor debe ser siempre quien inició la sesión: elija «Usuario conectado». |

El autor de la Composition no se muestra: por defecto son el profesional y la organización.

El botón **Abrir Profesionales** de este grupo abre la pantalla Profesionales (capítulo 6).

## 5.9 IPS (resumen del paciente)

![Grupo IPS (resumen del paciente)](img/21-configuracion/grupo-ips.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Perfil de la Composition | Perfil declarado en `Composition.meta.profile`: CompositionDONPS (guía) o CompositionDO (ejemplo de Postman). | CompositionDONPS (guía) | Si el validador de la plataforma rechaza CompositionDONPS. |
| Base canónica de los perfiles | Prefijo de cada `meta.profile`. | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition` | Solo si una nueva versión de la guía mueve los perfiles. |
| Incluir la sección de inmunizaciones | Sección opcional del IPS (capítulo 17). Problemas, alergias y medicamentos se envían siempre. | desactivado | Si los organizadores piden enviar inmunizaciones. |
| Incluir la sección de resultados | Sección opcional del IPS. | desactivado | Si los organizadores piden enviar resultados. |
| Incluir la sección de signos vitales | Sección opcional del IPS. | desactivado | Si los organizadores piden enviar signos vitales. |
| Base de perfiles IPS de las secciones opcionales | Prefijo de `meta.profile` de Immunization y de las Observation de resultados. | `http://hl7.org/fhir/uv/ips/StructureDefinition` | Solo si una nueva versión de la guía usa otros perfiles. |
| Origen de los medicamentos | Lista de medicamentos y recetas sin duplicados, solo la lista o solo las recetas activas. | Lista de medicamentos y recetas, sin duplicados | Si el establecimiento registra los medicamentos solo en uno de los dos lugares. |
| Permitir adjuntar PDF a la IPS | Muestra la casilla de PDF en Publicar IPS (capítulo 18). | activado | Desactívelo si la plataforma rechaza IPS con PDF. |
| Comportamiento al republicar | Con un IPS ya publicado desde PAIO: reemplazar el anterior (`relatesTo replaces`) o solo agregar uno nuevo (capítulo 19). | Reemplazar el IPS anterior | Si los organizadores piden conservar todos los IPS como independientes. |

No se muestran y siguen la guía: cantidad de signos vitales (1) y de resultados (20) enviados,
casilla de PDF marcada por defecto (no), código LOINC (`99999-9`) y título («Documento PDF») de la
sección PDF, límites de los PDF (5 archivos, 2048 KB por archivo, 5120 KB en total), validación
local antes de enviar (activada), URL remota de `$validate`, organización como autor y custodio
del DocumentReference (activado) y publicaciones mostradas en el historial (20).

## 5.10 Recepción

![Grupo Recepción](img/21-configuracion/grupo-receiving.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Tipos de documento listados | Tipos que se muestran en Documentos en la red: IPS (LOINC 60591-5), LAB (11502-2), ECR (68991-9), ONCO (115562-1). | IPS y LAB | Cuando el establecimiento participe en los tracks de notificación (ECR) u oncología (ONCO). |
| Importar signos vitales de un IPS recibido | Agrega los signos vitales de un IPS recibido a Importar elementos. Se guardan en una atención por cada documento recibido y nunca se vuelven a enviar en el IPS de este establecimiento. | Desactivado | Cuando se quiera traer a la historia los signos vitales que envían otros establecimientos (sección opcional de la guía). |

No se muestran y siguen la guía: filtro de estado (solo vigentes), documentos leídos para conocer
la organización emisora (20), categoría de Documentos de OpenEMR («Red Nacional»), formato del
resumen generado (PDF), aviso de documentos nuevos al Abrir (activado), importar elementos de la
IPS (permitido), regla para elementos que ya están en la historia (mismo código; mismo texto
cuando falta el código), comparar datos demográficos al Abrir (activado) y la categoría
(Consulta) y clase (AMB) de la atención que guarda los signos vitales recibidos.

Los grupos **Códigos ATC** y **Búsqueda en el MPI** no se muestran: todos sus ajustes siguen la
guía (tipo de código ATC activado, bloquear la publicación de un medicamento sin código ATC,
sistema `http://www.whocc.no/atc`; 2 campos mínimos sin cédula, botón Posibles coincidencias y
columna de documentos en la red visibles).

## 5.11 Valores que debe completar cada establecimiento

Antes de publicar, cada hospital debe completar:

1. URL base (si los organizadores indican otra), `client_id` y `client_secret` (Conexión).
2. Valor del identificador de la organización (Institución).
3. Valor del emisor (sourceId) (Institución).
4. El nombre del establecimiento en **Administrativo > Clínica > Centros** de OpenEMR.
5. Los sistemas de pasaporte y exequátur si los organizadores publican los oficiales (Identidad
   del profesional).
6. El identificador de cada profesional que publica (capítulo 6).

## 5.12 Ajustes que no se muestran

Los ajustes que no aparecen en la página conservan su valor guardado o, si nunca se guardaron, el
valor de la guía. Ni **Guardar** ni **Restaurar valores por defecto** los cambian. Si un
establecimiento necesita otro valor (por ejemplo una ruta nueva de la plataforma o la verificación
del certificado en producción), lo cambia el responsable técnico; el procedimiento está en el
manual técnico del módulo.

Si un ajuste que no se muestra tiene un valor no válido, **Guardar** no guarda nada y el aviso
rojo nombra ese ajuste («Estos ajustes no se muestran en esta página...»). Avise al responsable
técnico.

# 6. Profesionales

La pantalla **Profesionales** guarda, para cada usuario de OpenEMR que firma documentos, los
datos que la plataforma nacional exige en el recurso Practitioner (perfil PractitionerDO de la
guía nacional): tipo y número de identificador, especialidad y segundo apellido.

Estos datos se guardan en una tabla propia del módulo (`paio_dor_practitioner`). No se usan
los campos de usuario de OpenEMR (NPI, taxonomía, especialidad), que siguen el formato de
Estados Unidos. El nombre y el primer apellido se toman del usuario de OpenEMR.

## 6.1 Cómo se abre

1. Entre en **Configuración** del módulo (tarjeta Configuración de Inicio).
2. En el grupo **Identidad del profesional** pulse **Abrir Profesionales**.

![Grupo Identidad del profesional de Configuración con el botón Abrir Profesionales](img/06-profesionales/04-configuracion-profesional.png)

La pantalla requiere permiso de administrador (`admin/super`). Un médico sin ese permiso
recibe «Acceso denegado».

## 6.2 Lista de profesionales

Se listan los usuarios **activos** y **autorizados** de OpenEMR (los que pueden firmar
documentos clínicos), ordenados por apellido. Los usuarios de servicio inactivos no aparecen.

![Pantalla Profesionales con los médicos de prueba](img/18-manual/08-profesionales.png)

| Columna | Contenido |
| --- | --- |
| Usuario | Nombre de acceso de OpenEMR. |
| Nombre | Nombre y apellidos tal como están en el usuario de OpenEMR. |
| Tipo de identificador | Lista cerrada de la guía (VSTipoIdentifProfDO): **Cédula (CED)**, **Pasaporte (PAS)**, **Exequátur (EX)**. «Sin definir» deja al profesional sin identificador. |
| Número de identificador | Obligatorio cuando se elige un tipo. |
| Especialidad | Lista cerrada de la guía (CSEspecialidadDO). «Especialidad por defecto» usa la del ajuste de Configuración. |
| Segundo apellido | Se envía en la extensión SegundoApellidoDO. Opcional. |
| Estado | **Completo** si tiene tipo y número de identificador; **Sin identificador** en otro caso. |

El aviso amarillo indica cuántos usuarios no tienen identificador. Sus documentos no se
podrán publicar hasta completarlo: el módulo no inventa un identificador.

### Códigos de especialidad (CSEspecialidadDO)

| Código | Especialidad |
| --- | --- |
| MG | Medicina general |
| MI | Medicina interna |
| PED | Pediatría |
| GINOBS | Ginecología y obstetricia |
| CARD | Cardiología |
| ENF | Enfermería |
| FARM | Farmacia |

### Tipos de identificador (VSTipoIdentifProfDO)

| Código | Tipo | Formato aceptado |
| --- | --- | --- |
| CED | Cédula de identidad | 11 dígitos. Se aceptan guiones y espacios al escribir (`402-6941832-7`); se guardan solo los dígitos (`40269418327`). |
| PAS | Pasaporte | Letras, dígitos, punto, guion o barra, sin espacios, hasta 64 caracteres. |
| EX | Exequátur | Igual que el pasaporte. Ejemplo de la guía: `EX-TEST-0001`. |

## 6.3 Editar y guardar

Cada fila se edita directamente en la tabla y se guarda con su botón **Guardar**. Solo se
guarda esa fila. Tras guardar, la página se recarga, muestra «Perfil guardado.» y marca la
fila en verde.

![Fila guardada](img/06-profesionales/02-guardado.png)

Si un valor no es válido no se guarda nada: la fila se marca en rojo con el mensaje junto al
campo. Mensajes posibles:

| Mensaje | Causa |
| --- | --- |
| Ingrese el número del identificador para el tipo elegido. | Se eligió un tipo sin número. |
| Elija el tipo de identificador. | Se escribió un número sin tipo. |
| La cédula tiene 11 dígitos. | Tipo CED con un número que no tiene 11 dígitos. |
| Use solo letras, dígitos, punto, guion o barra (máximo 64). | Número de pasaporte o exequátur con otros caracteres. |
| Use solo letras, espacios, apóstrofo, punto o guion (máximo 60). | Segundo apellido con dígitos u otros signos. |
| Este usuario no puede firmar documentos. | El usuario dejó de estar activo o autorizado. |

![Validación de una fila](img/06-profesionales/03-validacion.png)

Para quitar el identificador de un profesional elija «Sin definir» y borre el número. La
fila se conserva vacía; no se borra.

Cada guardado, correcto o rechazado, deja una fila en la auditoría del módulo
(`paio_dor_audit`, acción `practitioner_save`) con el usuario que editó y el profesional
afectado.

## 6.4 Ajustes relacionados (Configuración, grupo Identidad del profesional)

| Ajuste | Valor por defecto | Uso |
| --- | --- | --- |
| Sistema del identificador para cédula (CED) | `https://digital.msp.gob.do/fhir/sid/cedula` | `identifier.system` cuando el tipo es CED. |
| Sistema del identificador para pasaporte (PAS) | `https://digital.msp.gob.do/fhir/sid/pasaporte` | `identifier.system` cuando el tipo es PAS. |
| Sistema del identificador para exequátur (EX) | `https://digital.msp.gob.do/fhir/sid/exequatur` | `identifier.system` cuando el tipo es EX. |
| Especialidad por defecto | MG (Medicina general) | `qualification.code` de un profesional sin especialidad. |

La guía no define el sistema del identificador del profesional y sus ejemplos lo envían sin
`system`. La regla CORE-004 exige sistema y valor, por eso el módulo siempre lo envía con el
valor de estos ajustes. Los valores de PAS y EX siguen la nomenclatura de la guía y deben
confirmarse con la plataforma.

## 6.5 Datos de prueba

Al instalar el módulo, si existen los usuarios de prueba `opsdoc01` a `opsdoc10`, se crean
sus perfiles con:

- Tipo **EX** y número `EX-TEST-0001` a `EX-TEST-0010`.
- Especialidades variadas (MG, MI, PED, GINOBS, CARD, ENF, FARM).
- Segundo apellido tomado de la última palabra del apellido guardado en OpenEMR
  («Salazar Fuentes» da «Fuentes»). Esta separación se hace solo una vez para estos datos de
  prueba; el módulo nunca separa apellidos durante el uso.

Son datos de prueba. Reemplácelos por los datos reales de cada profesional antes de publicar
en producción.

Reinstalar o actualizar el módulo no duplica estas filas ni cambia una fila ya editada: solo
se crea el perfil de un usuario de prueba que todavía no tenga uno.

Los usuarios de prueba guardan los dos apellidos juntos en el campo apellido de OpenEMR. Al
publicar, el apellido (`family`) se toma de ese campo tal cual. Si un profesional tiene los dos
apellidos en ese campo, corrija el usuario de OpenEMR para dejar solo el primer apellido.

# 7. Códigos ATC y Mapeo ATC

La guía nacional pide que cada medicamento del resumen del paciente (IPS) lleve un código de la
clasificación ATC (Anatomical Therapeutic Chemical) de la OMS, sistema
`http://www.whocc.no/atc`. El módulo ofrece dos caminos para que cada medicamento tenga su código:

1. **Código ATC al registrar.** El módulo agrega el tipo de código **ATC Medicamento** a OpenEMR.
   El médico lo elige en el selector de códigos del formulario de medicamentos.
2. **Mapeo ATC.** Una tabla de nombre de medicamento a código ATC para los medicamentos escritos
   como texto libre o recetados sin código.

Al publicar el IPS el módulo busca el código en este orden: primero el código ATC del propio
medicamento, después la tabla Mapeo ATC por nombre, y si no hay ninguno el medicamento queda
«sin código ATC» (ver 7.5).

## 7.1 Origen de los códigos y condiciones de uso

Fuente: **WHO Collaborating Centre for Drug Statistics Methodology, ATC classification index with
DDDs, 2026** (índice actualizado el 2026-01-20), https://atcddd.fhi.no/atc_ddd_index/.

Condiciones del Centro, revisadas el 2026-12-08
(https://atcddd.fhi.no/copyright_disclaimer/ y https://orders.atcddd.fhi.no/terms-of-use):

- Todo uso debe citar al WHO Collaborating Centre for Drug Statistics Methodology.
- No se permite copiar ni distribuir con fines comerciales.
- No se permite cambiar ni manipular el material: los códigos y los nombres en inglés se usan tal
  como están en el índice.
- El Centro promueve el uso del ATC en sistemas de salud electrónicos; las versiones nacionales
  deben ser gratuitas para los usuarios.
- El índice completo (Excel o XML) se compra por organización y por país. No se puede
  redistribuir en el módulo.

Por eso el módulo, que es gratuito, incluye solo los códigos usados en los ejemplos de la guía y
en la colección de prueba de la Conectatón:

| Código | Nombre en el índice ATC | Dónde aparece |
| --- | --- | --- |
| R03AC02 | salbutamol | Colección Postman («Salbutamol inhalado») |
| N02BE01 | paracetamol | Colección Postman («Acetaminofén oral») |
| C09CA01 | losartan | Colección Postman («Losartán») |
| A10BA02 | metformin | Colección Postman («Metformina») |
| A07CA | Oral rehydration salt formulations | Colección Postman, ver nota |
| L02BA01 | tamoxifen | Ejemplo oncológico de la guía 0.2.2 |
| J01CA04 | amoxicillin | Ejemplo de MedicationStatement de la guía (allí con RxNorm) |

Nota sobre A07CA00: la colección Postman usa `A07CA00` para «Sales de rehidratación oral». Ese
código **no existe** en el índice ATC (consultado el 2026-12-08). Las sales de rehidratación oral
son el grupo de 4.º nivel `A07CA`, que no tiene códigos de sustancia. El módulo incluye `A07CA` y
acepta códigos de 4.º nivel (5 caracteres) y de 5.º nivel (7 caracteres). Conviene informar el
error del ejemplo al equipo de la plataforma.

Los demás códigos los agrega cada establecimiento (ver 7.3), o el organismo nacional carga su
versión con licencia.

## 7.2 Elegir el código ATC al registrar un medicamento

1. Abra el paciente y la lista de **Medicamentos** (Cuestiones del paciente).
2. Agregue o edite un medicamento y pulse la lupa junto a **Título**.
3. En el selector de códigos elija **ATC Medicamento**. Aparecen los códigos cargados. Escriba en
   **Buscar por** parte del código o del nombre.
4. Pulse la fila del código y luego **Ok**. Guarde el medicamento.

![Selector de códigos con el tipo ATC Medicamento](img/07-atc/01-selector-codigos-atc.png)

El código queda guardado como `ATC:<código>`, por ejemplo `ATC:R03AC02`, y se ve al desplegar el
medicamento en la lista:

![Medicamento con su código ATC en la lista](img/07-atc/02-lista-medicamentos.png)

El tipo de código ATC se puede ocultar del selector con el ajuste «Tipo de código ATC en el
formulario de medicamentos» (ver 7.5).

## 7.3 Agregar otros códigos ATC al selector

Use **Administrativo > Codificación > Códigos** (pantalla estándar de OpenEMR), tipo de código **ATC
Medicamento**. Escriba el código y el nombre exactamente como en el índice ATC.

## 7.4 Mapeo ATC

Entre en **Módulos > PAIO Interoperabilidad DOR** y pulse la tarjeta **Mapeo ATC**. Solo la ven
los administradores (permiso `admin/super`).

![Mapeo ATC con las filas incluidas en el módulo y una agregada en el establecimiento](img/18-manual/09-mapeo-atc.png)

La pantalla tiene el formulario para agregar un mapeo y, debajo, la tabla.

**Agregar un mapeo**

1. **Nombre del medicamento**: como está escrito en la lista de medicamentos o en la receta.
2. **Código ATC**: de 5 o 7 caracteres, por ejemplo `A07CA` o `R03AC02`. La lista sugiere los
   códigos cargados. Se guarda en mayúsculas.
3. **Nombre ATC**: si se deja vacío se toma de la lista de códigos. Es obligatorio cuando el
   código no está cargado en OpenEMR.
4. Pulse **Guardar**. Aparece «Mapeo guardado.».

El nombre se compara sin distinguir mayúsculas, tildes ni espacios de más: «Losartán»,
«LOSARTAN» y « losartan » son el mismo medicamento. Cada nombre puede tener un solo mapeo. Si
el nombre ya existe aparece «Este nombre de medicamento ya tiene un mapeo.» y no se guarda nada.

![Nombre repetido rechazado](img/07-atc/04-mapeo-atc-duplicado.png)

Un código con forma incorrecta muestra «Ingrese un código ATC de 5 o 7 caracteres, por ejemplo
A07CA o R03AC02.».

**Editar** carga la fila en el formulario; **Guardar** aplica el cambio y **Cancelar** vuelve a
agregar. **Eliminar** pide confirmación y borra la fila.

![Edición de un mapeo](img/07-atc/05-mapeo-atc-editar.png)

**Filtro** busca por nombre del medicamento o por código.

La columna **Origen** indica «Incluido en el módulo» para las filas que trae el módulo (nombres de
los ejemplos de la guía) y «Agregado en el establecimiento» para las creadas o editadas en el
sitio. Cada alta, cambio y borrado queda en la auditoría del módulo.

Al actualizar el módulo, una fila incluida en el módulo que se haya borrado vuelve a aparecer. Las
filas editadas se conservan.

## 7.5 Ajustes

Estos ajustes no se muestran en Configuración: siguen la guía (sección 5.12).

| Ajuste | Valor por defecto | Significado |
| --- | --- | --- |
| Tipo de código ATC en el formulario de medicamentos | Activado | Muestra u oculta el tipo ATC Medicamento en el selector de códigos. El cambio se aplica al abrir cualquier página del módulo. |
| Medicamento sin código ATC | Bloquear la publicación hasta elegir un código ATC | Qué hace la vista previa de publicación del IPS con un medicamento sin código ATC ni fila en Mapeo ATC. La otra opción es «Enviar el medicamento como texto sin código». |
| Sistema de códigos ATC | `http://www.whocc.no/atc` | URI del sistema que se envía con cada código. Es la de la guía nacional; cámbiela solo si la plataforma lo pide. |

## 7.6 Problemas frecuentes

| Síntoma | Causa y solución |
| --- | --- |
| «ATC Medicamento» no aparece en el selector | El ajuste «Tipo de código ATC en el formulario de medicamentos» está desactivado, o se cambió y aún no se abrió el módulo. Abra Mapeo ATC una vez. |
| Mapeo ATC muestra «Tipo de código ATC no instalado» | Las instrucciones SQL del módulo no se aplicaron. Abra cualquier página del módulo o reinstale desde Módulos > Manejar módulos. |
| Falta un código en el selector | Solo vienen los códigos de la guía. Agréguelo en Administrativo > Codificación > Códigos (7.3). |

# 8. Menú e Inicio

## 8.1 Entrada en el menú

Con el módulo activo, el menú principal **Módulos** muestra una sola entrada,
**PAIO Interoperabilidad DOR**. El texto se puede cambiar en Configuración (ajuste «Etiqueta del
menú»). La entrada la ven los usuarios con acceso a datos demográficos de pacientes
(`patients/demo`).

![Menú Módulos con la entrada del módulo](img/01-base/02-menu-modulos.png)

## 8.2 Inicio

La entrada del menú abre la página de Inicio en una pestaña de OpenEMR:

- Título con el nombre del módulo, el país (ajuste «Nombre del país») y el establecimiento (nombre
  del centro de OpenEMR, sección 5.6).
- Indicador de conexión arriba a la derecha. Al abrir la página se comprueba la conexión con la
  plataforma: en verde «Conexión OK · servidor · token válido»; en rojo «Sin conexión» con el
  código HTTP cuando lo hay; «Sin configurar» si faltan las credenciales. Al pasar el ratón se ve
  el detalle.
- Tarjetas de las funciones: **Buscar paciente (MPI)**, **Documentos en la red** y **Publicar
  IPS** para el personal clínico; **Configuración** y **Mapeo ATC** solo para administradores.
  Cada usuario ve solo las tarjetas que su perfil permite (sección 2.4).
- Tabla **Últimas publicaciones**: los últimos intentos de publicación de IPS desde esta
  instancia, con fecha, paciente, cédula, documento (ID de índice y, si corresponde, el ID de
  índice que reemplaza) y estado. **Ver** abre el resultado del intento en Publicar IPS. Mientras
  no haya publicaciones muestra «Aún no se ha publicado ningún documento.»

Inicio de un profesional (usuario de prueba `opsdoc01`), sin las tarjetas de administración:

![Inicio de un profesional](img/18-manual/01-inicio-profesional.png)

Inicio de un administrador, con las tarjetas Configuración y Mapeo ATC:

![Inicio de un administrador](img/18-manual/02-inicio-administrador.png)

Las fechas de Últimas publicaciones son la hora del servidor de base de datos.

# 9. Buscar paciente en el MPI por cédula, Importar y Abrir

La pantalla **Buscar paciente (MPI)** consulta el Índice Maestro de Pacientes (MPI) de la
plataforma nacional por número de cédula. Si el paciente aún no tiene historia clínica en PAIO,
**Importar** la crea con los datos del MPI. Si ya la tiene, **Abrir** la muestra sin crear nada.

La búsqueda por nombre, apellido, fecha de nacimiento y otros filtros, y el botón
«Posibles coincidencias», se describen en el capítulo 10.

## 9.1 Permisos

La pantalla requiere acceso a datos demográficos de pacientes (`patients/demo`). Un usuario sin
ese permiso recibe «Acceso denegado». Cada búsqueda e importación queda registrada en la tabla
de auditoría del módulo (usuario, hora, paciente, resultado), sin el número de cédula.

## 9.2 Cómo se abre

En **Inicio** pulse **Buscar paciente** en la tarjeta **Buscar paciente (MPI)**. La pantalla
se abre en la misma pestaña del módulo.

![Pantalla Buscar paciente (MPI) vacía](img/03-mpi-search/01-buscar.png)

## 9.3 Buscar por cédula

1. Escriba la cédula en el campo **Cédula**. Puede escribirla con o sin guiones
   (`402-6941832-7` o `40269418327`); el módulo quita los guiones y los espacios.
2. Pulse **Buscar**. Con cédula se busca solo por cédula: el módulo envía al MPI
   `GET {URL base}{ruta FHIR del MPI}/Patient?identifier={sistema}|{cédula}`.
3. **Limpiar** vacía el formulario y los resultados.

Si la cédula contiene letras o símbolos no admitidos, aparece «Escriba la cédula: solo dígitos,
se admiten guiones.» y no se envía nada.

Si el MPI no tiene ningún paciente con esa cédula, aparece **Sin resultados**. No es un error.

![Búsqueda sin resultados](img/03-mpi-search/02-sin-resultados.png)

## 9.4 Resultados

La tabla muestra, para cada paciente del MPI:

| Columna | Contenido |
| --- | --- |
| Nombre(s) | Todos los nombres de pila, en el orden del MPI. |
| Apellidos | Primer apellido y, si el MPI lo envía, el segundo apellido. |
| Cédula / identificador | La cédula del sistema configurado. Si el registro no tiene cédula de ese sistema, se muestra el primer identificador tal como lo envía el MPI (por ejemplo un UUID). |
| Sexo, Nacimiento, Provincia | Datos del MPI. |
| ID MPI | Identificador del paciente en el MPI (`Patient.id`). |
| En PAIO | **Sí** si el paciente ya tiene historia clínica en PAIO; **No** en otro caso. |
| Botón | **Importar** (verde) si no está en PAIO; **Abrir** si ya está. |

![Resultado de la búsqueda de la cédula de prueba 40269418327, paciente aún no importado](img/03-mpi-search/03-resultados-importar.png)

Un paciente se considera **En PAIO** cuando se cumple una de estas condiciones, en este orden:

1. Ya fue importado con esa cédula (tabla de enlace del módulo).
2. Ya fue importado con ese ID MPI.
3. Una historia creada a mano en PAIO tiene esa cédula en el campo configurado
   (ajuste «Campo de OpenEMR que guarda la cédula»).

Solo cuentan las cédulas del sistema configurado (ajuste «Sistema del identificador del
paciente»). Un identificador de otro sistema nunca se usa para enlazar.

Cuando un registro no se puede importar, en lugar del botón aparece el motivo:

| Motivo | Qué significa |
| --- | --- |
| El registro del MPI no tiene un identificador del sistema configurado. | El paciente no tiene cédula del sistema configurado; no se puede enlazar de forma segura. |
| El registro del MPI no tiene nombre o primer apellido. | OpenEMR exige nombre y apellido (al menos dos letras). |
| El registro del MPI no tiene la fecha de nacimiento completa. | OpenEMR exige fecha completa (año, mes y día). |
| OpenEMR necesita el sexo Femenino o Masculino; el registro del MPI tiene otro valor. | El MPI envía «other» o «unknown», que OpenEMR no acepta al crear una historia. |

## 9.5 Importar

1. Pulse **Importar** en la fila del paciente.
2. El módulo vuelve a leer el paciente del MPI (`Patient/{ID MPI}`) y muestra los datos que va
   a crear. Revíselos.
3. Pulse **Confirmar importación**, o **Cancelar** para volver a la búsqueda sin crear nada.

![Confirmación de la importación con los datos del MPI](img/20-national-id/04-confirmar-importacion.png)

Al confirmar, el módulo:

- Crea la historia clínica con el servicio de pacientes de OpenEMR, con nombre(s), primer
  apellido, sexo, fecha de nacimiento, dirección, teléfono (móvil o de casa según el MPI) y
  correo electrónico.
- Guarda la cédula en el campo configurado: **Identificación nacional** (`ss`, valor por
  defecto), **ID externo** (`pubpid`) o solo en la tabla del módulo. Con el ajuste «Copiar la
  cédula también en ID externo» (activado por defecto) la cédula va también a **Identificador
  externo**, el número que OpenEMR muestra junto al nombre del paciente (sección 5.7).
- Guarda en la tabla de enlace del módulo (`paio_dor_patient_link`) la cédula con su sistema y
  tipo, el ID MPI, el **segundo apellido** y la fecha de importación.
- Registra la acción en la auditoría.
- Abre la historia clínica del paciente en la pestaña de paciente de OpenEMR.

![Historia clínica abierta después de importar](img/20-national-id/05-historia-importada.png)

### Segundo apellido

El segundo apellido se toma solo de la extensión **SegundoApellidoDO** del nombre en el MPI
(guía nacional 0.2.2). El apellido nunca se divide: un primer apellido compuesto como
«Pérez de la Rosa» se guarda completo como primer apellido. Si el MPI no envía la extensión, el
segundo apellido queda vacío. La URL de la extensión es un ajuste («URL de la extensión del
segundo apellido») con el valor de la guía por defecto.

### Sin duplicados

- La confirmación vuelve a comprobar si el paciente ya está en PAIO. Si alguien lo importó
  entre la búsqueda y la confirmación, el módulo abre esa historia y no crea otra.
- Dos importaciones simultáneas de la misma cédula se ordenan: la segunda espera a la primera
  y abre la historia creada.
- La tabla de enlace no admite dos filas para la misma historia ni para la misma cédula.
- La historia y el enlace se crean juntos: si uno falla, no queda ninguno.

## 9.6 Abrir

En una búsqueda posterior de la misma cédula la columna **En PAIO** muestra **Sí** y el botón
es **Abrir**. Abrir muestra la historia existente en la pestaña de paciente. No crea nada ni
cambia datos.

![Segunda búsqueda: el paciente ya está en PAIO y el botón es Abrir](img/18-manual/03-buscar-paciente.png)

## 9.7 Errores

Si la plataforma no responde o responde con error, la pantalla muestra un recuadro rojo:

| Situación | Mensaje |
| --- | --- |
| Faltan ajustes de conexión | «La configuración de conexión está incompleta» y el nombre de los ajustes a completar. |
| Red, tiempo agotado o certificado | El paso (token o consulta FHIR), la ruta y los ajustes a revisar. |
| HTTP 401 o 403 | La plataforma rechazó las credenciales o el token. Revise client_id y client_secret. El módulo pide un token nuevo una vez antes de mostrar el error. |
| HTTP 404 | Al leer un paciente: «Paciente no encontrado en el MPI». En la búsqueda: la ruta FHIR del MPI no existe. |
| HTTP 400 o 422 | Tabla con severidad, código, diagnóstico y expresión del OperationOutcome. |
| HTTP 500, 501 o 502 | El código, el detalle y la solicitud y hora que debe informar al equipo de la plataforma. |

Cada error queda en la auditoría del módulo.

## 9.8 Ajustes que usa esta pantalla

En **Configuración**, grupo **Paciente**, solo se muestra el tipo de identificador. Los demás no
se muestran y siguen la guía (sección 5.12):

| Ajuste | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| Sistema del identificador del paciente | `https://digital.msp.gob.do/fhir/sid/cedula` | Sistema de la cédula en la búsqueda y al enlazar. |
| Tipo de identificador del paciente | `CED` | Tipo que se guarda con el enlace cuando el MPI no lo envía. |
| Campo de OpenEMR que guarda la cédula | `ss` (Identificación nacional) | Dónde guarda la historia importada la cédula. |
| Copiar la cédula también en ID externo | Activado | Escribe la cédula también en `pubpid` y busca la historia también por ese campo. |
| URL de la extensión del segundo apellido | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO` | De dónde se lee el segundo apellido. |

También usa los ajustes de **Conexión** (URL base, ruta FHIR del MPI, credenciales, TLS y
tiempos de espera).

## 9.9 Direcciones internas del MPI

El MPI de prueba devuelve en `Bundle.link.url` y en `entry.fullUrl` direcciones del servidor
interno (`http://...:8080/fhir/...`). El módulo no las usa nunca: cualquier consulta posterior
se construye con la URL base configurada y el `Patient.id`.

## 9.10 Datos de prueba

Las capturas usan el paciente de prueba del MPI con cédula `40269418327` (ID MPI 1674), que no
corresponde a una persona real.

# 10. Buscar paciente por nombre, fecha de nacimiento y otros filtros; Posibles coincidencias

Este capítulo completa el capítulo 9. La pantalla **Buscar paciente (MPI)** permite buscar sin
cédula, con nombre, apellido, fecha de nacimiento y los filtros de **Más filtros**, y pedir al MPI
**Posibles coincidencias ($match)**. Los resultados usan los mismos botones **Importar** y
**Abrir** descritos en el capítulo 9.

Los permisos son los del capítulo 9 (`patients/demo`). Cada búsqueda y cada consulta de
coincidencias queda en la tabla de auditoría del módulo con los nombres de los campos usados y el
número de resultados, sin los valores escritos.

## 10.1 El formulario

![Formulario completo con Más filtros abierto](img/04-mpi-search-filters/01-formulario-completo.png)

Primera fila:

| Campo | Qué escribir | Parámetro enviado al MPI |
| --- | --- | --- |
| **Cédula** | Con o sin guiones (`402-6941832-7`). | `identifier={sistema}\|{cédula}` |
| **Nombre(s)** | Uno o más nombres, por ejemplo `María Altagracia`. | `given` |
| **Apellido (empieza por)** | El primer apellido completo o su comienzo: `bundl` encuentra `bundless` y `bundle 3`. | `family` |
| **Fecha de nacimiento** | Formato `dd/mm/aaaa`, por ejemplo `25/01/2001`. También se acepta `aaaa-mm-dd`. | `birthdate=2001-01-25` |

**Más filtros** abre una segunda fila. **Menos filtros** la cierra. Si alguno de estos campos
tiene un valor, la fila queda abierta después de buscar, para que el filtro en uso siempre se vea.

| Campo | Qué escribir | Parámetro enviado al MPI |
| --- | --- | --- |
| **Sexo** | Elija Femenino, Masculino, Otro o Desconocido. «Todos» no filtra. | `gender` |
| **Provincia** | Escriba o elija la provincia de la lista (las 31 provincias y el Distrito Nacional). Se acepta cualquier texto, porque el MPI guarda la provincia como texto libre. | `address-state` |
| **Teléfono** | Solo dígitos, de 7 a 15. El módulo quita espacios, guiones y paréntesis. | `phone` |
| **Correo electrónico** | Una dirección válida. | `email` |

Botones:

- **Buscar**: consulta `GET {URL base}{ruta FHIR del MPI}/Patient` con los campos llenos.
- **Posibles coincidencias ($match)**: ver 4.4.
- **Limpiar**: vacía el formulario y los resultados.

Los nombres, apellidos y provincias admiten letras (con tildes y ñ), dígitos, espacios, puntos,
apóstrofos y guiones. Las comas, barras verticales y otros símbolos se rechazan, porque en una
búsqueda FHIR cambian el sentido de la consulta. Un campo con un valor no válido muestra el motivo
debajo del campo y no se envía nada.

## 10.2 La regla de campos mínimos

- **Con cédula** se busca solo por cédula. Los demás campos se ignoran en la búsqueda.
- **Sin cédula** hay que llenar al menos **2** campos (valor por defecto). Los campos se combinan
  con «y»: el MPI devuelve solo los pacientes que cumplen todos.

Si faltan campos aparece «Sin cédula, complete al menos 2 campos. No se envió nada al MPI.» y no se
hace ninguna consulta. La regla vale también para **Posibles coincidencias**.

![Regla de campos mínimos](img/04-mpi-search-filters/02-regla-campos-minimos.png)

El número mínimo (2) es el ajuste «Campos mínimos sin cédula», que no se muestra en Configuración
(sección 5.12).

## 10.3 Resultados

Sobre la tabla se muestra el número de resultados y los criterios usados, por ejemplo
«3 resultado(s) en el MPI · Apellido empieza por "bundl" y Nacimiento 25/01/2001».

![Resultados de Apellido "bundl" y fecha 25/01/2001](img/04-mpi-search-filters/03-resultados-apellido-nacimiento.png)

Las columnas son las del capítulo 9, más **Documentos en la red**: el número de documentos del
paciente publicados en la red nacional. El conteo usa la misma consulta que la pantalla
«Documentos en la red» (tipos de documento y filtro de estado de **Configuración**, grupo
«Recepción»). Un guion (`-`) indica que no se contó; pase el ratón sobre él para ver el motivo:

- el registro del MPI no tiene cédula del sistema configurado (los documentos se buscan por ella);
- la consulta de documentos falló (se registra en la auditoría como `mpi_documents_count`);
- el resultado está más allá de los primeros 20 (cada conteo es una consulta más a la plataforma).

Un registro del MPI sin cédula del sistema configurado (por ejemplo el MPI 1673, que tiene un
identificador UUID) no se puede importar; la fila muestra el motivo en lugar de **Importar**.

## 10.4 Posibles coincidencias ($match)

**Posibles coincidencias ($match)** pide al MPI los pacientes que se parecen a los datos del
formulario, aunque no coincidan exactamente. El módulo envía `POST {URL base}{ruta FHIR del
MPI}/$match` con un recurso `Parameters`:

- `resourceType` = `Patient`;
- `resource` = un `Patient` (perfil PatientDO) con los campos llenos: cédula con su tipo, nombre(s),
  apellido, sexo, fecha de nacimiento, teléfono, correo y provincia.

En esta consulta el apellido se compara completo, no por su comienzo.

La tabla agrega la columna **Puntaje**: el grado de parecido que calcula el MPI (de 0 % a 100 %)
y, entre paréntesis, su calificación (segura, probable, posible, no coincide). Los candidatos
vienen ordenados por el MPI, del más parecido al menos parecido. Si el MPI no envía puntaje, la
celda queda vacía.

![Posibles coincidencias con puntaje](img/04-mpi-search-filters/04-posibles-coincidencias.png)

**Importar** y **Abrir** funcionan igual que en una búsqueda normal.

## 10.5 Errores

Los errores se muestran como en el capítulo 9:

- sin conexión o tiempo de espera agotado: el paso, la ruta y el ajuste que conviene revisar;
- HTTP 401 o 403: credenciales o token;
- HTTP 400 o 422: la tabla del OperationOutcome del MPI (severidad, código, diagnóstico,
  expresión);
- HTTP 500, 501 o 502: el código, el diagnóstico y la solicitud (`POST /fhir/$match` o
  `GET /fhir/Patient?...`) con la hora, para informar al equipo de la plataforma.

## 10.6 Ajustes

Estos ajustes no se muestran en Configuración: siguen la guía (sección 5.12).

| Ajuste | Valor por defecto | Efecto |
| --- | --- | --- |
| Campos mínimos sin cédula | 2 | Regla de 4.2. |
| Mostrar el botón Posibles coincidencias ($match) | Sí | Si se desactiva, el botón no aparece. |
| Mostrar la columna de documentos en la red | Sí | Si se desactiva, la columna no aparece y no se hacen las consultas de conteo. |

## 10.7 Datos de prueba

Las capturas usan los pacientes de prueba del entorno de la plataforma (MPI 1672, 1673 y 1674,
nacidos el 25/01/2001). No son datos reales.

# 11. Abrir: comparar datos del MPI y de PAIO, «Actualizar datos»

Cuando un paciente ya tiene historia clínica en PAIO, el botón **Abrir** de **Buscar paciente
(MPI)** compara primero los datos demográficos del MPI con los de la historia clínica. Si
coinciden, la historia se abre directamente. Si hay diferencias, aparece un panel para elegir qué
datos traer del MPI. Nada cambia en la historia clínica sin la confirmación del usuario.

## 11.1 Permisos y registro

- Requiere acceso a datos demográficos de pacientes (`patients/demo`), igual que la búsqueda.
- **Actualizar datos** solo se acepta desde el formulario del módulo (token CSRF de la sesión).
- Cada comparación y cada actualización queda en la tabla de auditoría del módulo con el
  usuario, la hora, el paciente y el resultado. La actualización registra los nombres de los
  campos cambiados, nunca sus valores.

## 11.2 Qué se compara

El módulo lee el paciente del MPI (`GET {URL base}{ruta FHIR del MPI}/Patient/{ID MPI}`) y
compara campo por campo:

| Campo | Dato en PAIO |
| --- | --- |
| Nombre(s) | Nombre y segundo nombre de la historia clínica |
| Primer apellido | Apellido |
| Segundo apellido | Tabla del módulo (extensión SegundoApellidoDO); solo si la historia se importó del MPI |
| Sexo | Sexo |
| Nacimiento | Fecha de nacimiento |
| Provincia | Estado / provincia de la dirección |
| Ciudad | Ciudad |
| País | Código de país |
| Teléfono | Teléfono móvil o de casa, según el uso que indique el MPI |
| Correo electrónico | Correo electrónico |

Reglas de la comparación:

- No cuentan como diferencia las mayúsculas, los espacios repetidos ni el formato del teléfono
  (se comparan solo los dígitos: `809-555-0138` y `(809) 555 0138` son iguales). Las tildes sí
  cuentan.
- Si el MPI no tiene un dato, no se muestra: la actualización solo trae datos del MPI, nunca
  borra datos de PAIO.
- Si el MPI tiene un dato que OpenEMR no acepta (fecha de nacimiento incompleta, correo mal
  formado), la fila aparece con «No disponible» en lugar de la casilla.

## 11.3 Sin diferencias

La historia clínica se abre en la pestaña del paciente y el módulo guarda la hora de la
comparación (`last_compared_at` en la tabla `paio_dor_patient_link`).

## 11.4 Con diferencias: el panel

![Panel de diferencias](img/05-demographics/01-panel-diferencias.png)

El panel muestra, por cada diferencia, el campo, el **Valor en el MPI** y el **Valor en PAIO**,
con una casilla en la columna **Actualizar**.

- **Actualizar datos**: escribe en la historia clínica solo los campos marcados, con el valor del
  MPI. Los campos sin marcar quedan como están. El módulo vuelve a leer el MPI en ese momento;
  no usa los valores de la pantalla. Luego abre la historia clínica.
- **Abrir sin actualizar**: abre la historia clínica sin cambiar nada.
- **Nueva búsqueda**: vuelve a la búsqueda sin abrir la historia.

![Panel con el primer apellido marcado](img/05-demographics/02-panel-marcado.png)

Si no se marca ningún campo y se pulsa **Actualizar datos**, aparece «No se marcó ningún campo.
No se cambió nada.» y la historia se abre.

![Resultado después de Actualizar datos](img/05-demographics/03-datos-actualizados.png)

Los datos se escriben con el servicio de pacientes de OpenEMR, con su validación habitual. El
segundo apellido se guarda en la tabla del módulo. Con el ajuste «Copiar la cédula también en ID
externo» activado, **Actualizar datos** también escribe la cédula del MPI en Identificación
nacional e Identificador externo cuando falta o es distinta, junto con los campos marcados
(sección 5.7). Si OpenEMR rechaza un valor, aparece «La
historia clínica no se actualizó.» con el detalle y el botón **Abrir sin actualizar**.

## 11.5 Si el MPI no responde

Si la lectura del MPI falla (paciente no encontrado, error de red, credenciales), la historia
clínica se abre igual, sin cambios, con un aviso en español que explica la causa. La falla
queda en la auditoría.

![Aviso cuando el MPI no responde](img/05-demographics/04-aviso-mpi.png)

## 11.6 Configuración

La opción **Comparar datos demográficos al Abrir** (activada por defecto; no se muestra en
Configuración, sección 5.12) controla esta función. Desactivada, **Abrir** abre la historia clínica
sin consultar el MPI.

## 11.7 Problemas frecuentes

| Mensaje | Qué hacer |
| --- | --- |
| «Esta historia clínica no está vinculada al paciente del MPI.» | La cédula o el ID MPI de la historia no corresponde al paciente elegido. Revise la historia y busque de nuevo. |
| «La historia clínica no existe.» | La historia se eliminó después de la búsqueda. Busque de nuevo. |
| «No se pudieron comparar los datos con el MPI.» | Revise la conexión en **Configuración** con **Probar conexión**. La historia se abre sin cambios. |

# 12. Documentos en la red y Ver documento

La pantalla **Documentos en la red** muestra los documentos clínicos que la red nacional tiene
publicados para un paciente de PAIO: resúmenes del paciente (IPS) e informes de laboratorio
(LAB). **Ver** abre cada documento en forma legible, con el PDF del laboratorio dentro de la
página.

Adjuntar un documento a la historia clínica, el aviso «Nuevo» y la importación de elementos de
un IPS se describen en los capítulos 13 y 14.

## 12.1 Permisos

La pantalla, la vista del documento y el PDF requieren acceso a datos clínicos del paciente
(`patients/med`). Un usuario sin ese permiso recibe «Acceso denegado». Cada búsqueda, cada
documento abierto y cada PDF mostrado quedan en la auditoría del módulo (usuario, hora,
paciente, resultado), sin el número de cédula.

## 12.2 Cómo se abre

En **Inicio** pulse **Ver documentos** en la tarjeta **Documentos en la red**.

## 12.3 Elegir el paciente y buscar

1. En **Paciente** elija el paciente. La lista muestra los pacientes importados desde el MPI
   (capítulo 9), con su cédula.
2. Pulse **Buscar documentos**.

El módulo consulta el registro de documentos de la red (transacción ITI-67):

```
GET {URL base}{ruta de búsqueda}?patient.identifier={sistema}|{cédula}&status={estado}&type={tipos}
```

- La clave de búsqueda es la **cédula** del paciente con su sistema, no el ID MPI.
- `type` lleva un código LOINC por cada tipo de documento activado en Configuración, separados
  por coma: IPS `60591-5`, LAB `11502-2` (también ECR `68991-9` y ONCO `115562-1` si se
  activan).
- `status` es el filtro de estado de Configuración. Con «Vigentes y reemplazados» el módulo
  hace dos consultas (`current` y `superseded`), porque la plataforma no acepta los dos valores
  en una sola.

Debajo del botón se recuerdan los tipos y el estado que se están consultando.

Una historia que no fue importada del MPI también se puede abrir con
`documents/index.php?pid={pid}` si su cédula está en el campo configurado («Campo de OpenEMR que
guarda la cédula»). Si el paciente no tiene cédula, aparece «Este paciente no tiene
identificador nacional. Importe primero el paciente desde el MPI.».

## 12.4 La lista

![Los 4 informes de laboratorio de la cédula de prueba 40269418327](img/08-documents/01-lista-lab.png)

![Lista con IPS de dos establecimientos, informes de laboratorio y las marcas Nuevo y Ya adjuntado](img/18-manual/04-documentos-red.png)

| Columna | Contenido |
| --- | --- |
| Tipo de documento | Resumen del paciente (IPS), Informe de laboratorio (LAB), u otro tipo con su código. |
| Fecha | Fecha del documento (`DocumentReference.date`) en la hora del servidor. Los más recientes primero. |
| Organización emisora | Establecimiento o laboratorio que publicó el documento. |
| Estado | **Vigente** (`current`), **Reemplazado** (`superseded`) o **Registrado por error**. |
| Ver | Abre el documento. |

Si la red no tiene documentos para el paciente aparece **Sin resultados**. No es un error.

### Organización emisora

El registro de la red de prueba no envía el autor ni el custodio en la entrada del índice. Para
mostrar la organización, el módulo lee el documento (ITI-68) y toma el nombre de la
organización custodia de la `Composition`. Lo guarda, de modo que cada documento se lee una sola
vez. El ajuste «Documentos leídos para conocer la organización emisora» (por defecto 20, 0 lo
desactiva) limita cuántos documentos se leen en cada búsqueda.

### Registro de documentos vistos

Cada documento de la lista queda registrado en la tabla del módulo `paio_dor_document_seen`
para esa historia, con la fecha de la primera vez que se listó. El capítulo 13 usa ese registro
para marcar los documentos nuevos.

## 12.5 Ver documento

**Ver** recupera el documento de la red (transacción ITI-68):

```
GET {URL base}{ruta de recuperación}   con {id} = ID de documento
```

El ID de documento se toma de `content.attachment.url` de la entrada del índice. La dirección
que trae la plataforma nunca se llama: el módulo toma solo el identificador y arma la dirección
con la URL base y la ruta de recuperación de Configuración. Si una dirección apunta a puertos
internos (8080, 8083 a 8087), tampoco se usa.

Solo se puede abrir un documento que apareció en la lista de ese paciente.

La vista muestra:

- **Encabezado**: título, tipo, fecha, estado, organización emisora, autor, paciente y perfil
  del documento (por ejemplo `BundleNPSDO` o `BundleLabDO`).
- **Identificadores de la plataforma** (desplegable): ID MPI, ID de índice
  (DocumentReference), ID del Bundle (repositorio) e ID de documento (recuperación). Son cuatro
  identificadores distintos y el módulo los guarda por separado.
- **Una sección por cada sección de la Composition**, con su texto y sus entradas.
- **Otros recursos del documento**, si los hay fuera de las secciones.

### Informe de laboratorio (LAB)

La sección «Informe de laboratorio» muestra el DiagnosticReport: estado, fechas, **conclusión**
y archivo adjunto. Si el informe trae resultados (Observation), aparecen debajo con su valor,
unidad y rango de referencia. Algunos laboratorios envían solo el PDF, sin resultados.

![Informe de laboratorio con la conclusión del DiagnosticReport](img/08-documents/02-ver-lab.png)

La sección «Documento PDF» (código `99999-9`) muestra el PDF dentro de la página.
**Descargar PDF** lo guarda en el equipo.

![PDF de Amadita Laboratorio Clínico dentro de la página](img/08-documents/03-ver-lab-pdf.png)

El aviso en inglés sobre los permisos del archivo lo pone el visor de PDF del navegador; su
idioma depende del navegador, no del módulo.

### Resumen del paciente (IPS)

Un IPS muestra sus tres secciones obligatorias: **condiciones** (problemas), **medicamentos** y
**alergias**, y cualquier otra sección que traiga (vacunas, resultados, signos vitales). Cada
entrada aparece como texto: diagnóstico con su código, estado clínico y de verificación,
inicio; medicamento con su código ATC, estado y dosis; alergia con su tipo, criticidad y
reacción.

![Documentos del paciente de ejemplo de la guía (cédula 00019980317)](img/08-documents/04-lista-ips.png)

![IPS de ejemplo de la guía con sus secciones de condiciones, medicamentos y alergias](img/08-documents/05-ver-ips.png)

![IPS publicado por otro establecimiento (Hospital B de prueba) visto desde PAIO](img/18-manual/05-ver-documento.png)

### Recursos no reconocidos

Un recurso de un tipo que el módulo no resume no se pierde: aparece como «Recurso no reconocido:
JSON sin procesar», en un bloque desplegable con su contenido.

## 12.6 Seguridad del contenido recibido

Los documentos vienen de otras instituciones y se tratan como contenido no confiable:

- Todo se muestra como texto. El HTML de los textos narrativos se convierte en texto; ningún
  HTML del documento se inserta en la página.
- El PDF se entrega con tipo `application/pdf` y `Content-Disposition` (`inline` para verlo,
  `attachment` para descargarlo), nunca como página web.
- El módulo no guarda el contenido de los documentos; cada vista los vuelve a pedir a la red.

## 12.7 Errores

| Situación | Mensaje |
| --- | --- |
| Faltan ajustes de conexión | «La configuración de conexión está incompleta» y el nombre de los ajustes a completar. |
| Red, tiempo agotado o certificado | El paso, la ruta y los ajustes a revisar. |
| HTTP 401 o 403 | La plataforma rechazó las credenciales o el token. El módulo pide un token nuevo una vez y repite la consulta antes de mostrar el error. |
| HTTP 404 en la recuperación | «Documento no encontrado en el repositorio.» |
| HTTP 404 en la búsqueda | La ruta de búsqueda no existe; avise al responsable técnico: «Ruta de búsqueda (ITI-67)» (sección 5.12). |
| HTTP 400 o 422 | Tabla con severidad, código, diagnóstico y expresión del OperationOutcome. Por ejemplo «status no reconocido para DocumentReference.». |
| HTTP 500, 501 o 502 | El código y la solicitud y hora que debe informar al equipo de la plataforma. |
| Documento que no está en la lista del paciente | «El documento no está en la lista de este paciente. Abra la lista de nuevo.» |

Cada error queda en la auditoría del módulo.

## 12.8 Ajustes que usa esta pantalla

Ajustes del grupo **Recepción** (en Configuración solo se muestra «Tipos de documento listados»;
los demás siguen la guía, sección 5.12):

| Ajuste | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| Tipos de documento listados | IPS y LAB | Tipos que se piden en la búsqueda (`type`). |
| Filtro de estado | Solo vigentes (`current`) | Estado que se pide en la búsqueda (`status`). |
| Documentos leídos para conocer la organización emisora | 20 | Lecturas ITI-68 por búsqueda cuando el índice no trae la organización. 0 lo desactiva. |

También usa, en **Conexión**, la URL base, «Ruta de búsqueda (ITI-67)» (`/DocumentReference`),
«Ruta de recuperación (ITI-68)» (`/documents/{id}`), las credenciales, TLS y los tiempos de
espera; y en **Paciente**, el sistema del identificador y el campo que guarda la cédula.

## 12.9 Datos de prueba

Las capturas usan datos de prueba de la red de la Conectatón:

- Cédula `40269418327` (ID MPI 1674): 4 informes de laboratorio publicados el 25 y el 30 de
  noviembre de 2026; el informe `cdbf8eb2...` es de Amadita Laboratorio Clínico y trae un PDF.
- Cédula `00019980317`: paciente de los ejemplos de la guía nacional, con IPS publicados por la
  colección de ejemplos. No está en el MPI; su historia de prueba se creó a mano en PAIO con la
  cédula en el campo Identificación nacional (`ss`), copiada también en Identificador externo.

Ninguno corresponde a una persona real.

# 13. Adjuntar documentos recibidos

Cuando un profesional abre un paciente que tiene documentos en la red nacional, PAIO le avisa
cuántos son nuevos desde la última atención y le deja elegir cuáles entran en la historia
clínica. Nada se guarda en la historia sin que el profesional lo pida.

- **Aviso de documentos nuevos** al pulsar **Abrir** (capítulo 9) y en **Documentos en la red**
  (capítulo 12).
- Marca **Nuevo** en cada documento que no se había visto en una atención anterior.
- **Adjuntar a la historia** guarda el PDF del documento, o un resumen generado cuando el
  documento no trae PDF, en los **Documentos** del paciente de OpenEMR.
- Un documento no se puede adjuntar dos veces al mismo paciente: el botón muestra **Ya
  adjuntado** con la fecha y el usuario.
- Cada acción queda en la auditoría del módulo.

Todos los datos de las capturas son datos de prueba del laboratorio de la plataforma.

## 13.1 Permisos

| Acción | Permiso de OpenEMR |
| --- | --- |
| Ver el aviso de documentos nuevos al Abrir | `patients/demo` para Abrir y `patients/med` para consultar los documentos. Sin `patients/med` la historia se abre sin aviso. |
| Documentos en la red, Ver documento, Adjuntar a la historia | `patients/med` |

Adjuntar es siempre un envío de formulario protegido con el token CSRF de OpenEMR. Un envío sin
token válido se rechaza y no guarda nada.

## 13.2 Aviso de documentos nuevos al Abrir

1. Busque el paciente en **Buscar paciente** (capítulo 9) y pulse **Abrir**.
2. El módulo compara los datos demográficos (capítulo 11) y consulta los documentos del paciente
   en la red (ITI-67, la misma consulta de **Documentos en la red**).
3. Si hay documentos que no se habían visto antes, aparece el aviso
   **«N documentos nuevos en la red desde la última atención»** con el botón **Ver
   documentos**. En ese caso la historia no se abre sola: pulse **Abrir historia clínica**
   cuando haya leído el aviso.

![Aviso al Abrir: 5 documentos nuevos en la red desde la última atención](img/09-attach/01-aviso-abrir.png)

Si no hay documentos nuevos, no aparece aviso y la historia se abre sola, como antes.

Si la plataforma no responde, el aviso dice «No se pudieron consultar los documentos de este
paciente en la red. Revise Documentos en la red.» y la historia se abre igual. El error queda en
la auditoría.

### Qué cuenta como nuevo

Cada **Abrir** empieza una atención. Un documento es **Nuevo** cuando el módulo lo vio por
primera vez para ese paciente en la atención actual:

- La primera vez que se abre un paciente, todos sus documentos en la red son nuevos.
- Al abrirlo de nuevo, solo son nuevos los documentos publicados desde la atención anterior.
- Durante la misma atención, la lista de **Documentos en la red** sigue marcando como nuevos
  los documentos que trajo el aviso.
- Si un paciente nunca se abrió con **Abrir**, en **Documentos en la red** son nuevos los
  documentos que aparecen por primera vez en esa búsqueda.

## 13.3 Marca «Nuevo» en Documentos en la red

**Ver documentos** en el aviso abre **Documentos en la red** con el paciente ya buscado. El
mismo aviso aparece encima de la lista y cada documento nuevo lleva la marca **Nuevo** junto al
tipo de documento.

![Lista con la marca Nuevo y el botón Adjuntar a la historia](img/09-attach/02-lista-nuevos.png)

## 13.4 Adjuntar a la historia

En la lista, cada documento tiene el botón **Adjuntar a la historia**:

1. Pulse **Adjuntar a la historia** en la fila del documento.
2. El módulo descarga el documento de la red (ITI-68) y lo guarda en los **Documentos** del
   paciente con el servicio de documentos de OpenEMR, en la categoría configurada
   (por defecto **Red Nacional**).
3. La pantalla de resultado muestra el archivo, la categoría, el usuario y la hora.

![El PDF del informe de laboratorio guardado en la categoría Red Nacional](img/09-attach/03-pdf-adjuntado.png)

Qué se guarda:

| Documento | Archivo guardado |
| --- | --- |
| Con PDF (por ejemplo un informe de laboratorio LAB) | El PDF tal como vino en el documento, sin cambios. Nombre: `LAB-{fecha}-{id}.pdf`. |
| Sin PDF (por ejemplo un resumen del paciente IPS) | Un resumen generado a partir del documento: encabezado, secciones y entradas, los mismos datos que muestra **Ver documento**. Nombre: `IPS-{fecha}-{id}-resumen.pdf` (o `.txt`, según Configuración). |

La fecha del nombre es la fecha del documento y el id son los primeros 8 caracteres del
identificador de recuperación del documento.

En **Ver documento** (capítulo 12) los mismos botones aparecen bajo el encabezado:

- **Adjuntar el PDF a la historia** cuando el documento trae PDF.
- **Adjuntar un resumen** para guardar además un resumen del mismo documento.
- **Adjuntar a la historia (resumen)** cuando el documento no trae PDF.

Desde la pantalla de resultado:

- **Abrir los Documentos del paciente** abre la pantalla **Documentos** de OpenEMR en la pestaña
  del paciente.
- **Volver a la lista** repite la búsqueda del paciente.
- **Ver documento** abre el documento recibido.

### Resumen de un IPS

![Un IPS sin PDF guardado como resumen en PDF](img/09-attach/07-ips-resumen.png)

El resumen es un archivo nuevo escrito por PAIO. La última línea dice «Resumen generado por
PAIO a partir del documento recibido de la red nacional.». El texto del documento se copia como
texto; nada del documento recibido se interpreta como código.

## 13.5 Ya adjuntado: sin duplicados

Un documento se adjunta una sola vez por paciente y por clase de archivo (PDF o resumen). Después
de adjuntarlo, la fila muestra **Ya adjuntado** con la fecha y el usuario, en lugar del botón.

![La fila del informe adjuntado muestra Ya adjuntado, fecha y usuario](img/09-attach/04-lista-ya-adjuntado.png)

Si alguien intenta adjuntarlo otra vez (por ejemplo desde otra ventana abierta antes, o dos
clics a la vez), el módulo no guarda un segundo archivo y responde:

![Segundo intento rechazado: Este documento ya está en la historia](img/09-attach/05-segundo-adjunto-rechazado.png)

La regla la aplica la base de datos (clave única por paciente, documento y clase de archivo),
así que vale también con varios usuarios al mismo tiempo. Si guardar el archivo falla, el
registro se libera y se puede intentar de nuevo.

## 13.6 El archivo en los Documentos del paciente

En la historia del paciente, menú **Documentos**, la categoría **Red Nacional** contiene los
archivos adjuntados, con la fecha en que se adjuntaron. Se ven, descargan y gestionan como
cualquier otro documento de OpenEMR.

![Documentos del paciente: categoría Red Nacional con el PDF y el resumen del laboratorio](img/09-attach/06-documentos-paciente.png)

El módulo no escribe en la carpeta de documentos directamente: usa el servicio de documentos de
OpenEMR, así que se respetan el método de almacenamiento y el cifrado configurados en la
instalación.

## 13.7 Configuración

Ajustes del grupo **Recepción** (en Configuración solo se muestra «Tipos de documento listados»;
los demás siguen la guía, sección 5.12):

| Opción | Por defecto | Uso |
| --- | --- | --- |
| Categoría de Documentos de OpenEMR | Red Nacional | Categoría donde se guardan los PDF y resúmenes. La categoría «Red Nacional» se crea al instalar el módulo si no existe. Si se escribe otro nombre y no existe, se crea la primera vez que se adjunta un documento. |
| Formato del resumen generado | Archivo PDF | Formato del resumen de un documento sin PDF: **Archivo PDF** o **Archivo de texto**. |
| Mostrar documentos nuevos de la red al Abrir | Activado | Con la opción desactivada, **Abrir** no consulta los documentos (una consulta menos a la plataforma) y no muestra aviso. La marca **Nuevo** sigue en **Documentos en la red**. |

![Opciones del grupo Recepción](img/09-attach/08-configuracion-recepcion.png)

## 13.8 Auditoría

Cada acción escribe una fila en la auditoría del módulo (`paio_dor_audit`) con fecha y hora,
usuario, paciente e identificador del documento:

| Acción | Resultado | Mensaje |
| --- | --- | --- |
| `document_attach` | ok | `kind pdf, OpenEMR document 15, category Red Nacional` |
| `document_attach` | error | `refused: already attached, kind pdf` (segundo intento) |
| `document_attach` | error | Tipo de error y código HTTP cuando falla la plataforma o el guardado |
| `documents_new_check` | ok | `ITI-67, 5 document(s), 5 new` (aviso al Abrir) |

La auditoría no guarda tokens, contraseñas ni el contenido de los documentos.

## 13.9 Mensajes de error

| Mensaje | Causa | Qué hacer |
| --- | --- | --- |
| «El documento no se adjuntó a la historia. Solicitud no válida» | El documento no está en la lista de este paciente. | Vuelva a buscar los documentos del paciente y adjunte desde la lista. |
| «El documento no se adjuntó a la historia. La recuperación del documento (ITI-68) respondió con HTTP …» | La plataforma no entregó el documento. | Ver la tabla de errores del capítulo 12. |
| «El documento no se adjuntó a la historia. Error inesperado» | OpenEMR no pudo guardar el archivo o crear la categoría. | Revise el registro de errores de OpenEMR (líneas `[PAIO DOR] document_attach`). |

## 13.10 Datos que guarda el módulo

| Tabla | Contenido |
| --- | --- |
| `paio_dor_attachment` | Paciente, identificador del documento, clase (pdf o resumen), id del documento de OpenEMR, categoría, nombre del archivo, usuario y hora. Una fila por paciente, documento y clase. |
| `paio_dor_care_start` | Hora del último **Abrir** de cada paciente; marca el inicio de la atención para el aviso de documentos nuevos. |
| `paio_dor_document_seen` | (capítulo 12) Primera vez que cada documento se listó para el paciente. |

Las tablas no se borran al desactivar o desinstalar el módulo.

# 14. Importar elementos de un IPS recibido

Desde **Documentos en la red**, un IPS (resumen del paciente) publicado por otro establecimiento
se puede revisar elemento por elemento y traer a la historia clínica de PAIO: problemas, alergias
y medicamentos. Solo se importa lo que el médico marca y confirma.

## 14.1 Permisos y auditoría

La pantalla requiere acceso a datos clínicos del paciente (`patients/med`). Cada confirmación
queda en la auditoría del módulo con el usuario, la hora, el paciente, el documento y la
cantidad de elementos creados por tipo. Los rechazos (paciente distinto, nada marcado, opción
desactivada) también quedan registrados.

## 14.2 Cómo se abre

1. Abra **Documentos en la red** (capítulo 12), elija el paciente y pulse **Buscar documentos**.
2. En una fila de tipo **Resumen del paciente (IPS)** pulse **Importar elementos**.

El botón aparece solo en los documentos IPS y solo cuando la opción **Permitir importar
elementos de la IPS** está activada en Configuración, grupo Recepción (activada por defecto).
Los informes de laboratorio no tienen este botón.

![Lista con el botón Importar elementos](img/15-import-ips/01-lista-importar.png)

## 14.3 Pantalla de revisión

El módulo vuelve a leer el documento de la red (ITI-68) y muestra:

- Paciente y cédula de PAIO, organización emisora y fecha del documento.
- Los elementos agrupados por la sección del IPS que los contiene (por ejemplo «Condiciones del
  Paciente» 11450-4, «Medicamentos» 10160-0, «Alergias» 48765-2). Las entradas que el documento
  no pone en ninguna sección aparecen en un grupo aparte, nunca se descartan.
- Por cada elemento: tipo (Problema, Alergia, Medicamento), texto, código, fecha de inicio, fecha
  de fin, estado en el documento y la columna **En la historia**.

Marcas de la columna **En la historia**:

| Marca | Significado | Casilla |
| --- | --- | --- |
| **Ya existe** | La historia ya tiene un elemento equivalente del mismo tipo (ver 14.6). | Sin marcar; se puede marcar si se quiere igual |
| **Ya importado** | Este elemento de este documento ya se importó antes. | Bloqueada |
| **Otro paciente** | El elemento pertenece a otro paciente. | Bloqueada |

Los elementos nuevos aparecen marcados. Revise la lista, desmarque lo que no quiera traer y pulse
**Importar elementos seleccionados**.

![Pantalla de revisión](img/15-import-ips/02-revision.png)

Códigos:

- Problemas con CIE-10 se guardan con el código como valor codificado, por ejemplo
  `ICD10:A97.9`.
- Medicamentos con ATC se guardan como `ATC:R03AC02`, aunque el código no esté en la lista ATC
  local. El módulo no agrega códigos a la lista ATC.
- Las alergias de los ejemplos de la guía traen solo texto («Sin código»); se crean con ese texto
  como título.
- Un código de un sistema que OpenEMR no conoce se muestra con la nota «solo como texto» y se
  guarda en el comentario del elemento.

## 14.4 Resultado

Al confirmar, el módulo crea un elemento en la historia por cada casilla marcada, con el
servicio de OpenEMR que usa la pantalla de Problemas (lista de problemas, alergias o
medicamentos):

- Título y código del documento.
- Fecha de inicio (y de fin cuando el documento la trae).
- Comentario: «Importado del IPS de {organización}, fecha del documento {fecha}. Estado en el
  documento: {estado}.»

La pantalla se muestra otra vez con el resumen («Elementos importados a la historia: 4
(Problemas 0, Alergias 1, Medicamentos 3)») y los elementos importados con la marca **Ya
importado**. **Abrir la historia** lleva al tablero del paciente.

![Resultado de la importación](img/15-import-ips/03-resultado.png)

![Historia del paciente después de importar](img/15-import-ips/05-historia-despues.png)

Cada elemento importado queda registrado en la tabla del módulo `paio_dor_import_item` (paciente,
documento, recurso, código, elemento creado, usuario, hora). La tabla no admite dos filas con el
mismo paciente, documento y recurso, así que un elemento nunca se importa dos veces, ni siquiera
con un doble clic o dos pestañas abiertas. Si se vuelve a abrir el mismo documento, esos
elementos aparecen como **Ya importado**.

## 14.5 Paciente distinto

Antes de crear nada, el módulo compara la cédula del paciente del documento con la cédula del
paciente de PAIO (sistema y número). Si no coinciden, la pantalla muestra «El identificador del
paciente en el documento no coincide con este paciente de PAIO. No se importó nada.», todas las
casillas quedan bloqueadas con la marca **Otro paciente** y no se crea ningún elemento. Lo mismo
ocurre si uno de los elementos marcados apunta a otro paciente dentro del documento.

![Documento de otro paciente](img/15-import-ips/04-otro-paciente.png)

Otros avisos:

| Aviso | Causa |
| --- | --- |
| «Marque al menos un elemento para importar.» | Se pulsó el botón sin ninguna casilla marcada. |
| «La selección no coincide con el documento. Abra la revisión otra vez. No se importó nada.» | El documento cambió o la página quedó vieja. |
| «Solo se pueden importar documentos IPS listados para este paciente. Abra la lista otra vez.» | El documento no es un IPS o no salió en la lista de este paciente. |
| «La importación de elementos del IPS está desactivada en Configuración (Recepción).» | La opción está apagada. |

Los errores de conexión con la plataforma se muestran igual que en **Ver documento** (capítulo 12).

## 14.6 Configuración

Ajustes del grupo **Recepción** (no se muestran en Configuración; siguen la guía, sección 5.12):

| Opción | Valor por defecto | Efecto |
| --- | --- | --- |
| Permitir importar elementos de la IPS | Activado | Muestra el botón **Importar elementos** y permite la pantalla. Apagada, el botón no aparece y la pantalla responde con el aviso de opción desactivada. |
| Regla para elementos que ya están en la historia | Mismo código; mismo texto cuando el elemento o la entrada de la historia no tiene código | Decide la marca **Ya existe**. |
| Importar signos vitales de un IPS recibido | Desactivado | Agrega los signos vitales del documento a la pantalla de revisión (ver 14.7). |

Valores de la regla:

- **Mismo código; mismo texto cuando el elemento o la entrada de la historia no tiene código** (por
  defecto): un elemento con código es equivalente si la historia tiene un elemento del mismo tipo
  con ese código; uno sin código, si tiene el mismo texto. Una entrada de la historia sin código
  (por ejemplo un medicamento de la lista, que recibe su código ATC solo al publicar) se compara
  por texto.
- **Mismo código o mismo texto**: basta con cualquiera de los dos.
- **Solo mismo código**: un elemento sin código nunca se marca.

El texto se compara sin mayúsculas, tildes ni signos («Penicilina / Amoxicilina» es igual a
«penicilina amoxicilina»). Solo se compara con elementos activos del mismo tipo (problema con
problemas, alergia con alergias, medicamento con medicamentos de la lista de medicamentos).

![Configuración, grupo Recepción](img/15-import-ips/06-configuracion-recepcion.png)

## 14.7 Signos vitales

Los signos vitales son una sección opcional del IPS en la guía nacional (CompositionDONPS,
sección 8716-3, 0 o 1). Por eso su importación está **apagada por defecto**. Con la opción
**Importar signos vitales de un IPS recibido** activada (Configuración > Recepción), la pantalla
de revisión agrega el grupo «Signos vitales» cuando el documento los trae. Si el documento no trae
signos vitales no pasa nada: no hay aviso ni error.

Qué se lee:

| Signo vital | Código LOINC | Unidades aceptadas |
| --- | --- | --- |
| Presión arterial (panel con sistólica 8480-6 y diastólica 8462-4) | 85354-9 | mm[Hg] |
| Frecuencia cardiaca | 8867-4 | /min |
| Frecuencia respiratoria | 9279-1 | /min |
| Temperatura corporal | 8310-5 | Cel, [degF] |
| Saturación de oxígeno | 2708-6, 59408-5 | % |
| Peso corporal | 29463-7 | kg, g, [lb_av] |
| Talla | 8302-2 | cm, m, [in_i] |
| Índice de masa corporal | 39156-5 | kg/m2 |
| Perímetro cefálico | 9843-4 | cm, [in_i] |

Se toman las Observation de la sección de signos vitales y, fuera de ella, las que tienen la
categoría `vital-signs`. Los valores se convierten a las unidades en que OpenEMR guarda los signos
vitales (libras, pulgadas, grados Fahrenheit); la pantalla de OpenEMR los muestra según su ajuste
de unidades.

Un signo vital que no se puede leer aparece en la lista con la marca **No se puede importar** y su
motivo («código de signo vital no admitido», «unidad no admitida», «sin valor numérico», «sin
fecha de medición»). Su casilla queda bloqueada y no impide importar los demás.

Al confirmar:

- Se crea una atención por cada documento recibido, con el motivo «Recibido por la red nacional:
  IPS de {organización}, fecha del documento {fecha}.», la fecha de la primera medición y el
  usuario que importa. Si más tarde se importan otros signos vitales del mismo documento, se usa
  la misma atención.
- Dentro de esa atención se crea un formulario de signos vitales por cada hora de medición, con
  la misma nota.
- Cada signo vital queda en `paio_dor_import_item`, así que no se importa dos veces (**Ya
  importado**).

Los signos vitales importados son datos de otro establecimiento: **nunca se vuelven a enviar** en
el IPS que publica este establecimiento. La sección de signos vitales de Publicar IPS solo usa los
signos vitales registrados aquí.

# 15. Publicar IPS: vista previa, avisos y validación


La pantalla **Publicar IPS** muestra el resumen del paciente (IPS) que PAIO enviaría a la red
nacional, sección por sección y con sus avisos, antes de que nada salga del hospital. Desde esta
vista previa no se publica nada: el envío al repositorio IPS es un paso aparte.

Se abre desde **Inicio > Publicar IPS**. Requiere el permiso clínico de OpenEMR
«Pacientes: historia médica» (`patients/med`).

## 15.1 Elegir el paciente y el autor

1. Escriba en **Paciente** el nombre, la cédula o el ID externo (al menos 2 caracteres) y pulse
   **Buscar paciente**.
2. En la lista pulse **Seleccionar** en la fila del paciente. Si ya tenía un paciente abierto en
   OpenEMR, la pantalla lo muestra directamente.
3. En **Autor (profesional)** elija el profesional que firma el documento. Por defecto es el
   primer profesional activo del equipo de cuidado del paciente que tiene perfil completo en
   **Profesionales**; si no hay ninguno, es el usuario conectado (ajuste «Autor por defecto en
   Publicar IPS»). Los usuarios marcados con `*` no tienen perfil en **Profesionales**.

![Buscar y seleccionar el paciente](img/10-ips/01-buscar-paciente.png)

![Publicar IPS con el paciente de prueba seleccionado y el autor opsdoc01](img/18-manual/06-publicar-ips.png)

Debajo del nombre del paciente se ve cómo está configurado el documento (perfil de la Composition,
autor, origen de los medicamentos y qué hacer con un medicamento sin código ATC). El enlace
**Cambiar en Configuración** abre el grupo «IPS (resumen del paciente)».

## 15.2 Qué contiene el IPS

El módulo arma un documento FHIR `Bundle` de tipo `document` con el perfil nacional
**BundleNPSDO** (guía FHIR DO 0.2.2):

| Recurso | Perfil | De dónde sale |
| --- | --- | --- |
| Composition (primera entrada) | **CompositionDONPS** por defecto, o CompositionDO (ajuste «Perfil de la Composition») | Construida por el módulo: tipo LOINC 60591-5, estado `final`, autor según el ajuste «Autor de la Composition», custodio la organización |
| Patient | PatientDO | Historia del paciente; cédula y segundo apellido de la importación desde el MPI |
| Practitioner | PractitionerDO | Usuario autor y su perfil en **Profesionales** (tipo y número de identificación, especialidad, segundo apellido) |
| Organization | OrganizationDO | Configuración: nombre del establecimiento, sistema y valor del identificador, tipo |
| Condition | ConditionDO | Problemas activos de la historia (código CIE-10 o CIE-11 como se registró) |
| AllergyIntolerance | AllergyIntoleranceDO | Alergias activas (código si lo tiene, si no el texto, como en el ejemplo de la guía) |
| MedicationStatement | MedicationStatementDO | Lista de medicamentos y recetas activas sin duplicados, con código ATC |

Reglas que aplica siempre:

- Cada recurso declara `meta.profile`.
- Cada entrada tiene un `fullUrl` `urn:uuid:` y todas las referencias apuntan a entradas del mismo
  documento.
- El identificador del documento usa el sistema del ajuste «Sistema del identificador de documento»
  (por defecto `https://digital.msp.gob.do/fhir/sid/documento`) y un UUID nuevo.
- El identificador del profesional lleva siempre su `system` (regla CORE-004), tomado de los ajustes
  del grupo «Identidad del profesional» según el tipo (CED, PAS o EX).
- Las tres secciones obligatorias del IPS van siempre: **Condiciones del Paciente** (LOINC 11450-4),
  **Alergias** (48765-2) y **Medicamentos** (10160-0). Una sección sin registros se envía vacía con
  el motivo `unavailable` y el texto «No hay información registrada en la historia clínica.».
- Solo se incluyen registros activos: sin fecha de fin o con fecha de fin futura.

Medicamentos: según el ajuste «Origen de los medicamentos» se toman de la lista de medicamentos, de
las recetas activas o de ambas. Con ambas, un mismo medicamento registrado en la lista y recetado
aparece una sola vez (mismo código ATC o mismo nombre, sin importar mayúsculas ni tildes). La
columna **Registrado en** muestra de dónde viene cada uno.

![Vista previa lista para publicar](img/10-ips/05-vista-previa.png)

En el ejemplo, el paciente de prueba tiene un problema con código CIE-10 (A97.9), una alergia
escrita como texto y el salbutamol registrado en la lista de medicamentos y también recetado: la
vista previa muestra un solo medicamento, con las dos etiquetas de origen y el código ATC R03AC02
tomado de **Mapeo ATC**.

## 15.3 Avisos

La caja verde **Listo para publicar** indica que no hay nada que bloquee. Si algo bloquea, la caja
roja **Publicación bloqueada** aparece, el botón **Publicar** queda desactivado y cada aviso que
bloquea lleva la etiqueta **Bloquea**.

| Aviso | Qué hacer |
| --- | --- |
| El paciente no tiene cédula | Importe el paciente desde el MPI o complete el campo de cédula (ajuste «Campo de OpenEMR que guarda la cédula») |
| El autor no tiene un perfil completo en Profesionales | Elija otro autor o complete su tipo y número de identificación en **Profesionales** (enlace en el aviso) |
| El autor no tiene especialidad | Solo informa: se envía la especialidad por defecto del ajuste |
| El valor del identificador de la organización no está definido | Complete «Valor del identificador de la organización» en Configuración |
| Medicamento sin código ATC | Elija el código en el selector ATC de la fila (15.4), o pida al responsable técnico cambiar el ajuste para enviarlo como texto (sección 5.12) |
| Un dato obligatorio de la guía falta (por ejemplo `Patient.birthDate`) | Complete el dato en la historia; el aviso indica el elemento que falta |

![Avisos que bloquean la publicación](img/10-ips/02-avisos.png)

## 15.4 Medicamento sin código ATC y selector ATC

El código ATC de cada medicamento se busca primero en el propio registro (tipo de código ATC
Medicamento) y después en **Mapeo ATC** por nombre (capítulo 7). Si no aparece, la fila se marca
**Sin código ATC** y muestra un selector:

1. Escriba o elija el **código ATC** (la lista ofrece los códigos ATC cargados).
2. Escriba el **nombre ATC** si el código no está en la lista; si está, puede dejarlo vacío.
3. Pulse **Guardar código ATC**. El nombre del medicamento y el código se guardan en Mapeo ATC y la
   vista previa se actualiza. La próxima vez ese nombre ya tiene código.

![Selector ATC en la fila del medicamento](img/10-ips/03-selector-atc.png)

![Código ATC guardado](img/10-ips/04-atc-guardado.png)

Qué pasa con un medicamento sin código depende del ajuste «Medicamento sin código ATC»:

- **Bloquear la publicación hasta elegir un código ATC** (por defecto): el aviso bloquea.
- **Enviar el medicamento como texto sin código**: el aviso solo informa y el medicamento se envía
  con su nombre en `medicationCodeableConcept.text`, sin `coding`.

![Medicamento enviado como texto](img/10-ips/08-sin-atc-como-texto.png)

## 15.5 Validar

El botón **Validar** revisa el documento y muestra el resultado debajo:

- **Validación local (reglas de la guía nacional)**, si el ajuste «Validar localmente antes de
  enviar» está activo. Revisa la estructura del documento, los elementos obligatorios, los
  `meta.profile`, las referencias y los códigos de los conjuntos de valores obligatorios
  VSTipoIdentifPacDO, VSTipoIdentifProfDO y VSEspecialidadDO.
- **Validación remota ($validate)**, si el ajuste «URL remota de $validate» tiene valor. El módulo
  envía el documento a esa URL y muestra el `OperationOutcome` en una tabla: gravedad, código,
  diagnóstico y ubicación. El validador de la Conectatón está en
  `http://169.58.127.30:8080/fhir/Bundle/$validate` (solo accesible desde redes autorizadas; no
  usa el token de OpenHIM).

Un aviso del validador remoto no impide publicar; un error sí debe corregirse. Los avisos
«CodeSystem is unknown» sobre LOINC, CIE-10 y ATC indican que el servidor de validación no tiene
esas terminologías cargadas, no un error del documento.

![Resultado de Validar](img/10-ips/06-validacion.png)

Cada validación queda en la auditoría del módulo (acción `ips_validate`).

## 15.6 Ver JSON

**Ver JSON** abre al final de la página el documento FHIR completo tal como se enviaría, para
revisarlo o copiarlo.

![Documento generado en JSON](img/10-ips/07-ver-json.png)

## 15.7 Ajustes que usa esta pantalla

Los que no se muestran en Configuración siguen la guía (sección 5.12):

| Grupo | Ajuste | Valor por defecto |
| --- | --- | --- |
| IPS | Perfil de la Composition | CompositionDONPS (guía); opción CompositionDO (ejemplo Postman) |
| IPS | Base canónica de los perfiles | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition` |
| IPS | Origen de los medicamentos | Lista y recetas, sin duplicados |
| IPS | Validar localmente antes de enviar | Activo |
| IPS | URL remota de $validate | Vacío (sin validación remota) |
| Códigos ATC | Medicamento sin código ATC | Bloquear la publicación |
| Códigos ATC | Sistema de códigos ATC | `http://www.whocc.no/atc` |
| Identidad del profesional | Autor de la Composition | Profesional y organización |
| Identidad del profesional | Autor por defecto en Publicar IPS | Profesional del equipo de cuidado con perfil completo; si no hay, el usuario conectado |
| Identidad del profesional | Sistema por tipo de identificación (CED, PAS, EX) | Ver capítulo 5 |
| Institución | Nombre, sistema y valor del identificador, tipo de la organización | Ver capítulo 5 |
| Institución | Sistema del identificador de documento | `https://digital.msp.gob.do/fhir/sid/documento` |
| Paciente | Sistema y tipo del identificador, campo de la cédula | Ver capítulo 5 |

# 16. Publicar el IPS, Verificar e historial


Desde la vista previa de **Publicar IPS** (capítulo 15), el botón **Publicar** envía el resumen
del paciente al repositorio nacional de IPS a través de OpenHIM (transacción IHE MHD ITI-65). Cada
intento, con éxito o con error, queda en el historial de publicaciones del paciente y en la tabla
**Últimas publicaciones** de Inicio.

Requiere el permiso clínico de OpenEMR «Pacientes: historia médica» (`patients/med`).

Todos los datos de las capturas son datos de prueba (paciente de prueba con cédula 40269418327).

## 16.1 Antes de publicar

En **Configuración** deben estar completos:

| Grupo | Ajuste | Para qué sirve |
| --- | --- | --- |
| Conexión | URL base, client_id, client_secret | Destino y credenciales del envío |
| Institución | Valor del emisor (sourceId) | Código del establecimiento que envía. Sin este valor el botón **Publicar** queda desactivado y aparece un aviso con el enlace **Abrir Configuración** |
| Institución | Valor del identificador de la organización | Autor y custodio del documento |
| IPS (no se muestra, sección 5.12) | Organización como autor y custodio del DocumentReference | Activado por defecto |
| IPS (no se muestra, sección 5.12) | Publicaciones mostradas en el historial del paciente | Cantidad de intentos que se listan (20 por defecto) |

El botón **Publicar** solo está activo cuando la vista previa no tiene avisos que bloquean.

![Botón Publicar en la barra de acciones](img/11-publish/01-boton-publicar.png)

## 16.2 Qué se envía

Al pulsar **Publicar**, el módulo vuelve a armar el IPS desde la historia (el mismo documento de la
vista previa) y lo envuelve en un `Bundle` de tipo `transaction` con el perfil nacional
**BundleTransaccDO**:

| Entrada | Perfil | Contenido |
| --- | --- | --- |
| List | ListDO | Conjunto de envío (SubmissionSet): código `submissionset`, estado `current`, emisor (sourceId) de Configuración |
| DocumentReference | DocumentReferenceDONPS | Estado `current`, masterIdentifier `urn:uuid`, tipo LOINC 60591-5, adjunto `application/fhir+json` que apunta al documento |
| Bundle | BundleNPSDO | El documento IPS de la vista previa |
| Patient | PatientDO | El paciente del documento |

El token de acceso se pide en el momento y nunca se guarda en la base de datos.

Un doble clic no publica dos veces: el botón se desactiva al primer clic y el servidor no acepta
dos veces el mismo formulario. Si otra persona está publicando al mismo paciente en ese momento,
aparece el aviso «Ya hay una publicación en curso para este paciente».

## 16.3 Resultado con éxito

Después del envío la pantalla muestra **Resultado de la publicación**:

- **ID de índice (DocumentReference)**: identificador del documento en el registro de índices.
- **ID del Bundle en el repositorio**: identificador del documento en el repositorio IPS.
- **ID de recuperación (documentId)**: identificador para recuperar el documento (ITI-68). La
  plataforma no lo devuelve al publicar; se completa al pulsar **Verificar**.
- **Identificador del documento** y **masterIdentifier**: los valores que envió PAIO.
- Los mensajes informativos que devolvió la plataforma.

![Resultado de una publicación con éxito](img/11-publish/02-resultado-exito.png)

## 16.4 Verificar

**Verificar** comprueba que la red devuelve lo que se envió:

1. Busca los IPS del paciente por su cédula con estado `current` y tipo 60591-5 (ITI-67) y ubica
   el documento enviado.
2. Recupera ese documento (ITI-68).
3. Compara el identificador del documento y la cédula del paciente con lo enviado.

![Verificación de la publicación](img/11-publish/03-verificacion.png)

Si el documento todavía no aparece en la búsqueda, el resultado es «La búsqueda de documentos
(ITI-67) aún no lista el documento»; espere unos segundos y pulse **Verificar** otra vez.

## 16.5 Resultado con error

Si la plataforma rechaza el documento, el resultado se muestra en rojo con la tabla de problemas
que devolvió (OperationOutcome): gravedad, código, diagnóstico y expresión. El intento queda en el
historial con estado **Error**.

![Resultado de una publicación rechazada](img/11-publish/04-resultado-error.png)

| Situación | Mensaje | Qué hacer |
| --- | --- | --- |
| Sin conexión o tiempo agotado | No se pudo conectar con la plataforma / La plataforma no respondió a tiempo. La tabla indica el paso, la ruta y los ajustes a revisar | Revise la URL base, los tiempos de espera y la red |
| HTTP 401 o 403 | La plataforma rechazó las credenciales o el token, también después de renovar el token una vez | Revise client_id y client_secret |
| HTTP 404 | Ruta de publicación no encontrada | Revise la ruta de publicación |
| HTTP 400 o 422 | La plataforma rechazó el documento. Vea los problemas abajo | Corrija en la historia lo que indica la tabla y publique otra vez |
| HTTP 409, paciente ambiguo | Error de registro duplicado | La plataforma tiene más de un registro con la cédula del paciente. Informe al equipo de la plataforma la cédula, la hora del intento y el masterIdentifier; volver a publicar no lo resuelve |
| HTTP 500, 501 o 502 | Error del servidor de la plataforma | Informe al equipo de la plataforma la solicitud ITI-65 y la hora del intento |

## 16.6 Historial y Últimas publicaciones

Debajo del resultado, **Historial de publicaciones de este paciente** lista los intentos más
recientes con fecha, estado, código HTTP, ID de índice, ID de recuperación, mensaje y estado de la
verificación. **Ver resultado** vuelve a mostrar el detalle de un intento y **Verificar** lo
comprueba en la red.

![Historial de publicaciones del paciente](img/11-publish/05-historial.png)

En **Inicio**, la tabla **Últimas publicaciones** muestra los últimos intentos de todos los
pacientes. **Ver** abre el resultado del intento en la pantalla Publicar IPS.

![Últimas publicaciones en Inicio](img/11-publish/06-inicio-ultimas-publicaciones.png)

Las fechas son la hora del servidor de base de datos.

## 16.7 Qué se guarda

Cada intento se guarda en la tabla del módulo `paio_dor_publication`: paciente, usuario, fecha,
estado, código HTTP, los cuatro identificadores por separado (índice, Bundle, recuperación e
identificador del documento), los problemas devueltos y una huella (SHA-256) del envío. No se
guardan el token, el client_secret ni el contenido del documento. Cada intento también deja una
fila de auditoría (`ips_publish`, `ips_verify`).

La organización de la conectatón pidió no republicar el mismo documento con datos cambiantes sin
coordinarlo: publique solo pacientes de prueba y las veces necesarias. El reemplazo de un IPS
anterior se explica en el capítulo 19.

# 17. Secciones opcionales del IPS


Por defecto el IPS que publica PAIO sigue la guía nacional: lleva solo las tres secciones
obligatorias (**Condiciones del Paciente**, **Alergias** y **Medicamentos**). Si los organizadores
lo piden, el administrador puede agregar tres secciones opcionales del IPS internacional desde
**Configuración**. Las tres vienen desactivadas.

| Sección | Código LOINC | De dónde sale en OpenEMR | Recurso FHIR y perfil |
| --- | --- | --- | --- |
| Inmunizaciones | 11369-6 | Vacunas del paciente (Inmunizaciones), con código CVX | `Immunization`, perfil IPS `Immunization-uv-ips` |
| Resultados | 30954-2 | Resultados de procedimientos y laboratorio (órdenes de procedimiento) | `Observation`, perfil IPS `Observation-results-laboratory-pathology-uv-ips` |
| Signos vitales | 8716-3 | Formulario de signos vitales del encuentro | `Observation`, perfiles de signos vitales de FHIR R4 (`bp`, `heartrate`, `bodyweight`, ...) |

La guía nacional 0.2.2 no define perfiles propios para estos recursos, por eso se usan los perfiles
base del IPS 2.0.0-ballot (la versión de la que depende la guía) y los de signos vitales de FHIR R4.

## 17.1 Activar las secciones

1. Abra **Inicio > Configuración** y vaya al grupo **IPS (resumen del paciente)**.
2. Marque las secciones que quiere enviar:
   - **Incluir la sección de inmunizaciones**
   - **Incluir la sección de resultados**
   - **Incluir la sección de signos vitales**
3. Revise los ajustes que acompañan a estas secciones y pulse **Guardar**.

![Grupo IPS de Configuración](img/21-configuracion/grupo-ips.png)

«Registros de signos vitales enviados» y «Resultados enviados» no se muestran en Configuración:
siguen la guía (sección 5.12).

| Ajuste | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| Incluir la sección de inmunizaciones | No | Agrega la sección Inmunizaciones |
| Incluir la sección de resultados | No | Agrega la sección Resultados |
| Incluir la sección de signos vitales | No | Agrega la sección Signos vitales |
| Base de perfiles IPS de las secciones opcionales | `http://hl7.org/fhir/uv/ips/StructureDefinition` | Prefijo de `meta.profile` de Immunization y de las Observation de resultados. Cámbielo solo si una nueva versión de la guía usa otros perfiles |
| Registros de signos vitales enviados | 1 | Cuántos formularios de signos vitales, los más recientes, se envían (1 a 20) |
| Resultados enviados | 20 | Cuántos resultados, los más recientes, se envían como máximo (1 a 100) |

Con las tres secciones desactivadas el documento es exactamente el mismo que sin esta función.

## 17.2 Qué se ve en Publicar IPS

En **Publicar IPS**, debajo del nombre del paciente, la línea de configuración indica
**Secciones opcionales**: «Ninguna (guía)» o la lista de las que están activas. Cada sección
opcional aparece después de las tres obligatorias, con la etiqueta **Sección opcional** y las
columnas Descripción, Código, Valor (o Lote en inmunizaciones) y Fecha.

![Vista previa con las tres secciones opcionales](img/12-optional-sections/02-vista-previa-secciones-opcionales.png)

Si una sección está activa pero el paciente no tiene registros, la vista previa lo indica con
«Sin registros. La sección opcional no se envía.» y el documento no lleva esa sección (en el IPS
estas secciones son opcionales).

### Inmunizaciones

![Sección Inmunizaciones](img/12-optional-sections/03-inmunizaciones.png)

- Se envían las vacunas aplicadas (estado «completed» o vacío, y «Partially Administered»).
  No se envían las rechazadas, las no aplicadas ni las marcadas como registradas por error.
- El código de la vacuna va con el sistema CVX (`http://hl7.org/fhir/sid/cvx`) y el nombre de la
  vacuna como texto. También se envían la fecha de aplicación, el lote y la nota.

### Resultados

![Sección Resultados](img/12-optional-sections/04-resultados.png)

- Se envían los resultados con estado final, preliminar o corregido (o sin estado) de las órdenes
  de procedimiento activas del paciente. No se envían los cancelados ni los marcados con error.
- Si el código del resultado es un código LOINC (por ejemplo `718-7`), va como coding LOINC. Si no,
  el resultado viaja solo con su nombre como texto.
- Un valor numérico se envía como cantidad con su unidad (UCUM cuando la unidad tiene forma de
  código UCUM, por ejemplo `g/dL`). Un valor no numérico («Positivo») se envía como texto.
- También se envían el rango de referencia, la interpretación (normal, anormal, alto, bajo) y la
  organización como responsable del resultado (el perfil IPS lo exige).

### Signos vitales

![Sección Signos vitales](img/12-optional-sections/05-signos-vitales.png)

- Se envía una Observation por cada valor registrado en el formulario de signos vitales: presión
  arterial (sistólica y diastólica), frecuencia cardiaca, frecuencia respiratoria, temperatura,
  saturación de oxígeno, peso, talla, índice de masa corporal y perímetro cefálico. Los valores en
  cero o vacíos no se envían.
- OpenEMR guarda peso, talla y temperatura en libras, pulgadas y grados Fahrenheit. El módulo los
  convierte a las unidades UCUM de los perfiles de FHIR: `kg`, `cm` y `Cel`.

## 17.3 Validación

**Validar** aplica también las reglas locales a los recursos de las secciones opcionales: estado,
código, paciente, fecha, responsable de los resultados y unidad UCUM de los signos vitales. Con el
validador remoto configurado, el documento se envía completo a `$validate`.

![Validación con las secciones opcionales](img/12-optional-sections/06-validacion.png)

Con los datos de prueba, el validador de los organizadores responde sin errores. Los avisos son de
terminología: ese servidor no tiene cargados LOINC, CIE-10, ATC ni CVX.

## 17.4 Problemas frecuentes

| Situación | Qué hacer |
| --- | --- |
| La sección está activa pero no aparece en el documento | El paciente no tiene registros que cumplan las reglas de 12.2. Revise la vacuna, el resultado o el formulario de signos vitales en la historia |
| Un resultado aparece sin código LOINC | El resultado no tiene un código LOINC en OpenEMR. Se envía con su nombre como texto, lo que el perfil IPS permite |
| El validador remoto rechaza una unidad de un resultado | La unidad registrada no es un código UCUM válido. Corrija la unidad del resultado en OpenEMR |
| Los organizadores piden volver al contenido de la guía | Desmarque las tres casillas y pulse **Guardar**, o use **Restaurar valores por defecto** del grupo IPS |

# 18. Adjuntar PDF de la historia al IPS


En **Publicar IPS** el profesional puede incluir en el IPS uno o más PDF que ya están en los
**Documentos** del paciente en OpenEMR (por ejemplo, un informe de laboratorio guardado desde la
red). Cada PDF elegido viaja dentro del documento como un recurso `Binary` con el perfil nacional
`BinaryDO` (`contentType: application/pdf`, contenido en base64). Todos los PDF quedan en una
sección propia del IPS, con código LOINC `99999-9` y título **Documento PDF**, igual que en los
documentos de laboratorio de la guía.

La decisión es de cada publicación: si la casilla no está marcada, el IPS sale sin PDF.

La guía nacional no define una sección de PDF para el IPS. Se comprobó con el validador de los
organizadores que un IPS con esta sección es aceptado (ver 18.5).

## 18.1 Ajustes

Abra **Inicio > Configuración**, grupo **IPS (resumen del paciente)**.

![Grupo IPS de Configuración](img/21-configuracion/grupo-ips.png)

En Configuración solo se muestra «Permitir adjuntar PDF a la IPS». Los demás ajustes de esta
tabla siguen la guía (sección 5.12).

| Ajuste | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| Permitir adjuntar PDF a la IPS | Sí | Muestra la casilla **Adjuntar PDF de la historia** en Publicar IPS. Desactivado, la casilla no aparece y el IPS nunca lleva PDF. |
| Casilla de PDF marcada por defecto | No | Estado de la casilla al abrir Publicar IPS. |
| Código LOINC de la sección PDF | `99999-9` | Código de la sección que lleva los PDF. |
| Título de la sección PDF | Documento PDF | Título de esa sección dentro del IPS. |
| Máximo de PDF por publicación | 5 | Cantidad de PDF que se pueden adjuntar a un IPS (1 a 20). |
| Tamaño máximo de un PDF (KB) | 2048 | Un PDF más grande se rechaza antes de enviar. |
| Tamaño máximo de todos los PDF de una publicación (KB) | 5120 | Suma de los PDF elegidos. Por encima de este valor no se envía nada. |

El PDF viaja en base64, alrededor de un tercio más grande que el archivo. Un documento muy grande
puede ser rechazado por la plataforma; por eso los límites son ajustes.

## 18.2 Marcar la casilla y elegir los PDF

1. Abra **Inicio > Publicar IPS** y seleccione el paciente.
2. Debajo de los avisos aparece la casilla **Adjuntar PDF de la historia**, con los límites
   vigentes.

   ![Casilla Adjuntar PDF de la historia](img/14-attach-pdf-to-ips/02-casilla-adjuntar-pdf.png)

3. Marque la casilla. Se muestra la lista de los PDF del paciente en **Documentos**, del más
   reciente al más antiguo, con fecha y tamaño. Solo se ofrecen archivos PDF
   (`application/pdf`); otros documentos del paciente (imágenes, textos) no aparecen. Tampoco
   aparecen los documentos borrados ni los de categorías que su usuario no puede abrir.
4. Marque los PDF que quiere enviar y pulse **Actualizar vista previa**.

   ![Lista de PDF del paciente](img/14-attach-pdf-to-ips/03-selector-pdf.png)

Un PDF que ya supera el límite por archivo aparece marcado **Supera el límite**.

## 18.3 Vista previa con la sección PDF

La vista previa muestra al final la sección **Documento PDF** (LOINC `99999-9`), con el nombre,
el tipo, el tamaño y la fecha de cada archivo. **Ver JSON** muestra los recursos `Binary` con el
perfil `BinaryDO`; para no llenar la pantalla, el contenido base64 se muestra recortado, pero el
documento que se envía lleva el archivo completo.

![Sección Documento PDF en la vista previa](img/14-attach-pdf-to-ips/04-vista-previa-seccion-pdf.png)

![Publicar IPS con un PDF adjunto](img/14-attach-pdf-to-ips/05-publicar-ips-con-pdf.png)

**Validar** y **Publicar** usan la misma selección de PDF que muestra la vista previa.

## 18.4 PDF que superan los límites

Si un PDF supera el tamaño por archivo, si la suma supera el límite por publicación, si se
eligieron más PDF de los permitidos, o si el archivo no es un PDF válido, la pantalla muestra un
aviso **Bloquea** y **Publicar** queda desactivado. No se envía nada a la plataforma hasta quitar
el archivo de la selección (o hasta que el administrador cambie el límite).

![PDF que supera el límite por archivo](img/14-attach-pdf-to-ips/07-pdf-supera-limite.png)

Si la casilla está marcada pero no hay ningún PDF elegido, un aviso informa que el IPS se envía
sin PDF.

## 18.5 Validación y publicación

Con un PDF elegido, **Validar** revisa el documento con las reglas locales y con el validador de
los organizadores (`$validate`). Prueba del 8 de diciembre de 2026, paciente de prueba, un PDF de
14 KB: 0 errores; las advertencias son las mismas de un IPS sin PDF (códigos LOINC, CIE-10 y ATC
que el servidor de validación no tiene cargados).
Los mensajes de tipo **Información** «does not match any known slice» sobre el recurso `Binary`
y la sección PDF indican que la guía no tiene un lugar previsto para ellos; no son errores.

![Resultado de Validar con un PDF](img/14-attach-pdf-to-ips/06-validacion-con-pdf.png)

Al publicar, el resultado es el de cualquier IPS (capítulo 16). El IPS recuperado de la red trae la
sección **Documento PDF** y el mismo archivo.

![Resultado de la publicación con PDF](img/14-attach-pdf-to-ips/08-resultado-publicacion-con-pdf.png)

## 18.6 Qué se envía

- Un recurso `Binary` por PDF: perfil `BinaryDO`, `contentType` `application/pdf`,
  `securityContext` que apunta al paciente del documento y el archivo en base64.
- Una sección de la Composition con el código y el título de los ajustes, un texto que lista los
  archivos y una referencia a cada `Binary`.
- Sin casilla marcada, o con el ajuste **Permitir adjuntar PDF a la IPS** desactivado, el IPS no
  lleva ni la sección ni recursos `Binary`.

# 19. Republicar el IPS: reemplazar el anterior o solo agregar uno nuevo


Cuando un profesional publica el IPS de un paciente que PAIO ya publicó antes, el módulo sigue el
ajuste **Comportamiento al republicar**. Cada establecimiento elige la opción según lo que haga la
plataforma nacional (ver 19.3).

Todos los datos de las capturas son datos de prueba (paciente de prueba con cédula 40269418327).

## 19.1 El ajuste

En **Configuración**, grupo **IPS**, ajuste **Comportamiento al republicar**:

| Opción | Qué envía el módulo |
| --- | --- |
| **Reemplazar el IPS anterior** (por defecto) | El nuevo DocumentReference lleva `relatesTo` con código `replaces` y destino `DocumentReference/{ID de índice}` de la última publicación exitosa de PAIO para ese paciente. Si el paciente no tiene ninguna publicación exitosa, no se envía `relatesTo`. |
| **Solo agregar uno nuevo** | No se envía `relatesTo`. Cada publicación es un documento independiente en la red. |

![Ajuste Comportamiento al republicar](img/13-republish/01-ajuste-republicar.png)

Reglas:

- El destino del reemplazo es siempre la publicación exitosa más reciente del paciente (estado
  «Publicado» con ID de índice). Los intentos con error nunca se usan como destino, porque la
  plataforma no guardó nada de ellos.
- El destino se calcula en el momento de publicar, con la publicación del paciente bloqueada, así
  dos publicaciones simultáneas no pueden reemplazar el mismo documento.
- Solo cuentan las publicaciones hechas desde este PAIO. Los documentos que otros establecimientos
  publicaron para el paciente no se reemplazan.

## 19.2 Dónde se ve el reemplazo

El resultado de la publicación muestra la fila **Documento reemplazado (ID de índice)** con el ID
de índice del IPS anterior:

![Resultado de una publicación que reemplaza el IPS anterior](img/13-republish/02-resultado-reemplazo.png)

En el historial de publicaciones del paciente, bajo el ID de índice aparece «reemplaza el ID de
índice ...». En el ejemplo, la publicación 1680 reemplaza a la 1678; el intento con error de las
01:36 no se tomó como destino:

![Historial con el documento reemplazado](img/13-republish/03-historial-reemplazo.png)

En **Inicio**, la tabla **Últimas publicaciones** muestra lo mismo en la columna Documento:

![Inicio con el documento reemplazado](img/13-republish/04-inicio-reemplazo.png)

El ID reemplazado queda guardado en la columna `replaced_index_id` de `paio_dor_publication`.

## 19.3 Qué hace la plataforma de República Dominicana

Prueba del 9 de diciembre de 2026 contra la plataforma de pruebas del conectatón, con el paciente
de prueba (cédula 40269418327) y la opción **Reemplazar el IPS anterior**:

| Momento | Búsqueda ITI-67 `status=current` (IPS, LOINC 60591-5) | Búsqueda ITI-67 `status=superseded` |
| --- | --- | --- |
| Antes de republicar | 1678 | ninguno |
| Después de republicar (HTTP 200, nuevo índice 1680 con `relatesTo replaces DocumentReference/1678`) | 1678 y 1680 | ninguno |

Resultado:

- La plataforma acepta la transacción con `relatesTo` (HTTP 200) y guarda `relatesTo` en el nuevo
  DocumentReference.
- La plataforma **no** marca el documento anterior como reemplazado (`superseded`): los dos IPS
  quedan en estado `current` y ambos aparecen en la búsqueda de documentos.
- El nuevo documento tardó unos segundos en aparecer en la búsqueda ITI-67.

Por eso:

- Con **Reemplazar el IPS anterior**, la red guarda la relación entre los dos documentos, pero hoy
  quien consulta ve ambos IPS como vigentes. Si la plataforma empieza a aplicar `replaces`, el
  anterior pasará a `superseded` sin ningún cambio en PAIO.
- Con **Solo agregar uno nuevo**, el resultado visible en la red es el mismo (ambos vigentes), sin
  la relación entre ellos.
- Los organizadores pidieron no republicar el mismo documento con datos cambiantes sin
  coordinarlo con ellos. Republique solo cuando la historia del paciente cambió.

# 20. Recorrido completo entre dos establecimientos

Este capítulo muestra el circuito completo de la Conectatón entre dos instancias de PAIO que usan
la misma plataforma nacional de prueba: buscar al paciente en el MPI, importarlo, ver sus
documentos en la red, adjuntarlos, importar elementos de un IPS, registrar una nueva atención,
republicar el IPS y ver la actualización desde el otro establecimiento.

La prueba se hizo el 9 de diciembre de 2026 (hora UTC) con el paciente de prueba de la plataforma,
cédula 40269418327 (ID del MPI 1674). Todos los datos clínicos son de prueba. Sirve como guía para
que cada hospital repita el recorrido con su propia instancia.

## 20.1 Recorrido completo

### Las dos instancias

| Dato | Instancia A | Instancia B |
| --- | --- | --- |
| Uso | instancia de desarrollo de PAIO | instancia temporal creada solo para esta prueba |
| Dirección | `https://local.telehealth-paho.test:8443` | `https://localhost:19443` |
| Contenedores y volúmenes | los de PAIO | propios (proyecto de Docker Compose aparte, puertos 19080 y 19443) |
| Código del módulo | carpeta `paho-openemr-dor-inter` | la misma carpeta, montada solo lectura |
| Nombre del establecimiento | PAIO Hospital - Republica Dominicana | Hospital B (prueba) |
| Valor del identificador de la organización | PAIO-LOCAL-TEST | HOSPITAL-B-PRUEBA |
| Valor del emisor (sourceId) | paio-local-test | hospital-b-prueba |
| Credenciales de la plataforma | las de prueba | las mismas de prueba |
| Comportamiento al republicar | Reemplazar el IPS anterior (por defecto) | Reemplazar el IPS anterior (por defecto) |
| Adjuntar PDF al IPS | casilla desmarcada (por defecto) | casilla desmarcada (por defecto) |

Las únicas diferencias entre A y B son valores de la Configuración del módulo. El código es el
mismo y no se modificó ningún archivo de OpenEMR. En la instancia A también está cargada la URL de
`$validate` remoto, que en B quedó vacía (valor por defecto).

La instancia B se instaló como indica el capítulo 4: **Instalar**, **Habilitar**, Configuración
(URL base, credenciales y datos del establecimiento), **Guardar** y **Probar conexión** («Conexión
OK»). En Profesionales se cargó un identificador de prueba para el médico que publica.

![Inicio de la instancia B](img/17-recorrido/B-01-inicio.png)

### Paso 1. Instancia A: buscar al paciente y ver sus documentos

1. **Buscar paciente (MPI)** con la cédula. El paciente ya estaba en A (importado en una prueba
   anterior), por eso la fila muestra **Sí** y el botón **Abrir**. Con **Abrir** se comparan los
   datos y aparece el aviso de documentos nuevos en la red.

   ![Búsqueda por cédula en A](img/17-recorrido/A-02-mpi-busqueda.png)

2. **Documentos en la red** lista los IPS y los informes de laboratorio del paciente.

   ![Documentos en la red en A](img/17-recorrido/A-04-documentos-red.png)

3. **Ver** en el informe de laboratorio de Amadita muestra el resumen y el PDF. El PDF ya estaba
   adjuntado a la historia, por eso aparece **Ya adjuntado** con fecha y usuario en lugar del
   botón.

   ![Informe de laboratorio en A](img/17-recorrido/A-05-lab-ver.png)

4. En otro informe de laboratorio (índice 1411), **Adjuntar el PDF a la historia** guarda el PDF
   original en Documentos, categoría Red Nacional. Un segundo intento se rechaza con **Ya
   adjuntado**.

   ![PDF de laboratorio adjuntado en A](img/17-recorrido/A-06-lab-adjuntado.png)

### Paso 2. Instancia B: importar al paciente y usar el IPS de A

1. **Buscar paciente (MPI)** con la cédula. En B el paciente no existe: **Importar**, revisar los
   datos y confirmar. La historia se crea y se abre.

   ![Confirmar la importación en B](img/17-recorrido/B-p1-03-confirmar-importacion.png)

2. **Documentos en la red**: B ve los IPS publicados por A (organización emisora «PAIO Hospital -
   Republica Dominicana») y los laboratorios. Todos llevan la marca **Nuevo** porque es la primera
   atención en B.

   ![Documentos en la red en B](img/17-recorrido/B-p1-05-documentos-red.png)

3. **Ver** en el IPS más reciente de A: organización emisora, autor, paciente y las secciones
   Condiciones del Paciente, Medicamentos y Alergias.

   ![IPS de A visto desde B](img/17-recorrido/B-p1-06-ver-ips.png)

4. **Adjuntar un resumen** guarda el resumen del IPS en Documentos de la historia, categoría Red
   Nacional. Un segundo intento con el mismo documento se rechaza con **Ya adjuntado**.

   ![Resumen adjuntado en B](img/17-recorrido/B-p1-07-adjuntar-resumen.png)

5. **Importar elementos**: los tres elementos (dengue, salbutamol y penicilina) llegan marcados
   porque la historia de B está vacía. Al confirmar se crean 3 elementos. Si se vuelve a enviar
   la misma selección, no se crea nada: «Ya importados, no se crearon otra vez: 3».

   ![Revisión de elementos en B](img/17-recorrido/B-p1-08-importar-revision.png)

   ![Resultado de la importación en B](img/17-recorrido/B-p1-09-importar-resultado.png)

### Paso 3. Instancia A: nueva atención y nueva publicación

1. Con las pantallas habituales de OpenEMR se registró una nueva visita (**Formulario Nuevo
   Encuentro**), un problema con código CIE-10 I10 y el medicamento Losartán en la lista de
   medicamentos (pantalla **Incidencia** de OpenEMR, una vez para el problema y otra para el
   medicamento).

   ![Nuevo encuentro en A](img/17-recorrido/A-p2-encuentro.png)

   ![Nuevo problema en A](img/17-recorrido/A-p2-problema.png)

2. **Publicar IPS**: la vista previa incluye el problema nuevo y Losartán con código ATC C09CA01
   tomado del Mapeo ATC. **Publicar** devuelve HTTP 200 con el ID de índice nuevo y, como la
   Configuración dice «Reemplazar el IPS anterior», el ID de índice del IPS que reemplaza.

   ![Resultado de la publicación en A](img/17-recorrido/A-p2-publicar-resultado.png)

3. **Verificar** busca el documento con ITI-67 y lo recupera con ITI-68. Después de verificar, el
   historial guarda también el ID de recuperación (documentId).

   ![Verificación en A](img/17-recorrido/A-p2-verificar.png)

### Paso 4. Instancia B: ve la actualización de A

1. **Documentos en la red** en B muestra el IPS nuevo de A en la primera fila. El IPS anterior
   conserva **Ya adjuntado (resumen)**.

   ![Documentos en la red en B después de republicar](img/17-recorrido/B-p2-05-documentos-red.png)

2. El IPS nuevo trae Hipertensión esencial (primaria) y Losartán además de los elementos
   anteriores.

   ![IPS nuevo de A visto desde B](img/17-recorrido/B-p2-06-ver-ips.png)

3. **Importar elementos**: solo llegan marcados los dos elementos nuevos. Los que ya se habían
   importado del IPS anterior aparecen como **Ya existe**. Al confirmar se crean 2 elementos.

   ![Resultado de la importación del IPS nuevo en B](img/17-recorrido/B-p2-09-importar-resultado.png)

   Al abrir otra vez la revisión, los dos aparecen como **Ya importado** y no se pueden marcar.

   ![Revisión después de importar en B](img/17-recorrido/B-p2-08-importar-revision.png)

### Paso 5. Instancia B publica y A ve la actualización de B

1. En B se registró una visita y el medicamento Amoxicilina con las pantallas de OpenEMR y se
   publicó el IPS de B. Es la primera publicación de B, por eso no reemplaza ningún documento.

   ![Resultado de la publicación en B](img/17-recorrido/B-p3-publicar-resultado.png)

   ![Inicio de B con la publicación](img/17-recorrido/B-p3-inicio.png)

2. En A, **Documentos en la red** muestra el IPS de «Hospital B (prueba)» como **Nuevo**.

   ![Documentos en la red en A con el IPS de B](img/17-recorrido/A-p3-05-documentos-red.png)

3. **Ver** muestra la organización emisora y el autor de B. Los elementos que B importó de A
   llevan la nota «Importado del IPS de PAIO Hospital - Republica Dominicana».

   ![IPS de B visto desde A](img/17-recorrido/A-p3-06-ver-ips.png)

4. **Importar elementos**: solo Amoxicilina llega marcada. Los problemas, la alergia, Losartán y
   Salbutamol ya están en la historia de A y aparecen como **Ya existe**. Al confirmar se crea 1
   elemento; un segundo envío no crea nada.

   ![Revisión del IPS de B en A](img/17-recorrido/A-p3-08-importar-revision.png)

   ![Resultado de la importación en A](img/17-recorrido/A-p3-09-importar-resultado.png)

### Registro de la prueba

Horas en UTC del 9 de diciembre de 2026. «HTTP» es la respuesta de la plataforma cuando el módulo
la registra; las páginas del módulo respondieron 200 en todos los pasos.

| Hora | Instancia | Paso | Resultado | Identificadores |
| --- | --- | --- | --- | --- |
| 02:05:40 | B | Probar conexión | Conexión OK, 2263 ms | |
| 02:06:32 | A | Buscar por cédula | 1 resultado, ya en PAIO | MPI 1674, pid 101 |
| 02:06:38 | A | Documentos en la red (ITI-67) | 7 documentos | IPS 1682, 1680, 1678; LAB 1413, 1411, 1372, 1369 |
| 02:06:39 | A | Ver LAB (ITI-68) | BundleLabDO con PDF; PDF ya adjuntado | índice 1413, documento cdbf8eb2... |
| 02:07:58 | B | Importar del MPI | historia creada | MPI 1674, pid 1 |
| 02:08:11 | B | Documentos en la red (ITI-67) | 7 documentos | IPS de A: 1682 |
| 02:08:12 | B | Ver IPS de A (ITI-68) | BundleNPSDO, 3 secciones | documento 9067715d... |
| 02:08:15 | B | Adjuntar resumen | creado; segundo intento rechazado | documento OpenEMR 3 |
| 02:08:21 | B | Importar elementos | 3 creados; segundo envío 0 | |
| 02:10 a 02:12 | A | Encuentro, problema y medicamento | guardados en pantallas de OpenEMR | encuentro 32, problema I10, Losartán |
| 02:12:09 | A | Publicar IPS (ITI-65) | HTTP 200, reemplaza 1682 | índice 1684, Bundle 3a508567f8626e3fb7186f7bbbfb4e369c7424ad |
| 02:12:23 | A | Verificar (ITI-67 e ITI-68) | verificado | documentId 3a508567f8626e3fb7186f7bbbfb4e369c7424ad |
| 02:12:37 | B | Documentos en la red | 8 documentos, 1684 primero | |
| 02:13:35 | B | Importar elementos del IPS 1684 | 2 creados; 3 «Ya existe»; segundo envío 0 | |
| 02:15:45 | B | Publicar IPS (ITI-65) | HTTP 200 | índice 1686, Bundle 441f7c06c455bf4ac1ce025ca5adfe91c79d8ce0 |
| 02:15:50 | B | Verificar | verificado | documentId 441f7c06c455bf4ac1ce025ca5adfe91c79d8ce0 |
| 02:16:07 | A | Documentos en la red | 9 documentos, 1686 de Hospital B primero | |
| 02:16:09 | A | Adjuntar resumen del IPS de B | creado; segundo intento rechazado | documento OpenEMR 33 |
| 02:17:54 | A | Importar elementos del IPS 1686 | 1 creado (Amoxicilina); segundo envío 0 | |
| 02:20:41 | A | Adjuntar PDF del LAB 1411 | creado; segundo intento rechazado | documento OpenEMR 34, LAB-20261130-c5bef41a.pdf |

Al final, una búsqueda ITI-67 del paciente con estado `current` devuelve 9 documentos: 4 LAB, los
IPS 1678, 1680, 1682 y 1684 de A (desde 1680, cada uno con `relatesTo replaces` al anterior) y el
IPS 1686 de B. Con estado `superseded` devuelve 0.

### Lo que se observó

- **La plataforma no marca como reemplazado el IPS anterior.** A envía `relatesTo replaces` y la
  plataforma lo guarda, pero el IPS anterior sigue «Vigente» en la lista de B. Es el mismo
  resultado del capítulo 19. Por eso B ve los dos IPS de A y debe abrir el más reciente (primera
  fila, fecha más nueva).
- **El ID de recuperación (documentId) aparece después de Verificar.** La respuesta de la
  publicación trae el ID de índice y el ID del Bundle. El documentId se completa al pulsar
  **Verificar**.
- **Medicamentos de la lista sin código.** La lista de medicamentos de OpenEMR no guarda código;
  el módulo agrega el código ATC al publicar (Mapeo ATC). Cuando ese IPS vuelve desde la red, la
  regla «Ya existe» ahora compara por texto con las entradas de la historia que no tienen código
  (capítulo 14). Antes de esta corrección, Losartán y Salbutamol llegaban marcados en A y se
  habrían duplicado.
- **Marcar a propósito un elemento «Ya existe»** lo importa otra vez. Es el comportamiento del
  capítulo 14: la marca avisa, el médico decide.
- **El médico que publica necesita nombre y apellido** en su usuario de OpenEMR. En B, el usuario
  `admin` sin nombre bloqueó la publicación con el aviso «Practitioner.name.given es obligatorio»;
  se corrigió completando el nombre del usuario.
- En una instalación nueva de OpenEMR algunos textos propios de OpenEMR aparecen en inglés (por
  ejemplo «Message Center»). No son textos del módulo.

### Cómo repetir el recorrido

1. Dos instancias con el módulo instalado (capítulo 4), cada una con su nombre de establecimiento,
   identificador de la organización y emisor. Credenciales de cada hospital.
2. En cada instancia, Profesionales con el identificador del médico que publica, y usuario con
   nombre y apellido.
3. Seguir los pasos 1 a 5 con el paciente de prueba que indiquen los organizadores.
4. Publicar solo cuando haga falta: los organizadores pidieron no republicar el mismo documento
   muchas veces con datos distintos.

# 21. Solución de problemas por código HTTP

Cada pantalla del módulo muestra los errores de la plataforma en un recuadro rojo con el paso
(token, MPI, ITI-65, ITI-67 o ITI-68), la ruta usada y los ajustes que conviene revisar. Cada error
queda en la auditoría del módulo (`paio_dor_audit`). Esta tabla reúne los casos de todas las
pantallas.

## 21.1 Antes de cualquier respuesta HTTP

| Situación | Mensaje | Qué hacer |
| --- | --- | --- |
| Faltan ajustes de conexión | «La configuración de conexión está incompleta» y el nombre de los ajustes a completar | Complete URL base, client_id y client_secret en Configuración (capítulo 5). |
| El servidor no responde | «No se pudo conectar con la plataforma» | Revise «URL base» y la red del servidor de OpenEMR. |
| Tiempo agotado | «La plataforma no respondió a tiempo» | Revise la red y los ajustes «Tiempo máximo de conexión» y «Tiempo máximo de respuesta». |
| Certificado | «Error del certificado TLS» | Revise la URL base; avise al responsable técnico por «Verificar el certificado TLS» (desactivado en el laboratorio de prueba, sección 5.12). |
| Sin resultados | «Sin resultados» | No es un error: el MPI o el registro no tienen datos para esa búsqueda. |

## 21.2 Respuestas HTTP de la plataforma

| Código | Dónde | Qué significa | Qué hacer |
| --- | --- | --- | --- |
| 400 o 422 | MPI, Documentos en la red, Publicar IPS, `$validate` | La plataforma rechazó la consulta o el documento. La pantalla muestra la tabla del OperationOutcome: gravedad, código, diagnóstico y expresión. | Corrija lo que indica la tabla. En una publicación, corrija la historia y publique otra vez. |
| 401 o 403 | Todas, y Probar conexión | La plataforma rechazó las credenciales o el token. El módulo pide un token nuevo una vez y repite la consulta antes de mostrar el error. | Revise client_id y client_secret con **Probar conexión** (sección 5.5). Si son correctos, informe a los organizadores. |
| 404 | Lectura de un paciente del MPI | «Paciente no encontrado en el MPI». | Busque de nuevo; el paciente pudo cambiar en el MPI. |
| 404 | Búsqueda en el MPI o Probar conexión | La ruta FHIR no existe. | Avise al responsable técnico: «Ruta FHIR del MPI» (sección 5.12). |
| 404 | Documentos en la red (ITI-67) | La ruta de búsqueda no existe. | Avise al responsable técnico: «Ruta de búsqueda (ITI-67)» (sección 5.12). |
| 404 | Ver documento o Adjuntar (ITI-68) | «Documento no encontrado en el repositorio.» | Vuelva a buscar los documentos del paciente; revise «Ruta de recuperación (ITI-68)». |
| 404 | Publicar IPS (ITI-65) | Ruta de publicación no encontrada. | Avise al responsable técnico: «Ruta de publicación (ITI-65)» (sección 5.12). |
| 409 | Publicar IPS (ITI-65) | «Error de registro duplicado»: la plataforma tiene más de un registro con la cédula del paciente. | Informe al equipo de la plataforma la cédula, la hora del intento y el masterIdentifier. Volver a publicar no lo resuelve. |
| 500, 501 o 502 | Todas | Error del servidor de la plataforma. La pantalla muestra el código, el diagnóstico, la solicitud y la hora. | Informe al equipo de la plataforma la solicitud (por ejemplo ITI-65 o `GET /fhir/Patient`) y la hora del intento. |

## 21.3 Mensajes del módulo que no son errores HTTP

| Mensaje | Pantalla | Qué hacer |
| --- | --- | --- |
| «Publicación bloqueada» con avisos **Bloquea** | Publicar IPS | Resuelva cada aviso (sección 15.3): cédula del paciente, perfil del autor en Profesionales, identificador de la organización, código ATC, dato obligatorio de la guía o PDF fuera de límites. |
| «Ya hay una publicación en curso para este paciente» | Publicar IPS | Espere a que termine la otra publicación. |
| «La búsqueda de documentos (ITI-67) aún no lista el documento» | Verificar | Espere unos segundos y pulse **Verificar** otra vez. |
| «Este documento ya está en la historia» o **Ya adjuntado** | Adjuntar a la historia | El documento ya se adjuntó; no se guarda un segundo archivo. |
| «El identificador del paciente en el documento no coincide con este paciente de PAIO. No se importó nada.» | Importar elementos | El IPS es de otro paciente; no importe sus elementos. |
| «Esta historia clínica no está vinculada al paciente del MPI.» | Abrir | Revise la historia y busque de nuevo. |
| «Este paciente no tiene identificador nacional. Importe primero el paciente desde el MPI.» | Documentos en la red | Importe el paciente desde el MPI o complete la cédula en el campo configurado. |
| «Acceso denegado» | Cualquier página | El usuario no tiene el permiso de la sección 2.4. |
| «Practitioner.name.given es obligatorio» | Publicar IPS | Complete el nombre del usuario autor en OpenEMR. |

## 21.4 Dónde buscar más información

- **Auditoría del módulo**: tabla `paio_dor_audit` (acción, usuario, fecha, paciente, resultado y
  mensaje).
- **Historial de publicaciones**: Publicar IPS, sección «Historial de publicaciones de este
  paciente», y tabla `paio_dor_publication`.
- **Registro de errores de OpenEMR**: líneas que empiezan con `[PAIO DOR]`.

# 22. Glosario

| Término | Significado |
| --- | --- |
| ATC | Clasificación Anatómica, Terapéutica, Química de medicamentos de la OMS. Sistema `http://www.whocc.no/atc`. |
| BundleNPSDO | Perfil nacional del documento IPS (Bundle de tipo `document`). |
| BundleTransaccDO | Perfil nacional del Bundle de tipo `transaction` que se envía en ITI-65. |
| Cédula | Identificador nacional del paciente. Con su sistema, es la clave para buscar en el MPI y en el registro de documentos. |
| CIE-10 | Clasificación Internacional de Enfermedades, 10.ª revisión. Códigos de los problemas. |
| client_id y client_secret | Credenciales del establecimiento ante la plataforma. Las entregan los organizadores; nunca se escriben en documentos ni en archivos del repositorio. |
| Composition | Primer recurso del documento IPS: título, autor, custodio y secciones. |
| current y superseded | Estados de un DocumentReference: vigente y reemplazado. |
| CVX | Códigos de vacunas usados en la sección opcional de inmunizaciones. |
| DocumentReference | Entrada del registro de índices que describe un documento publicado. |
| FHIR | Estándar HL7 para intercambiar datos clínicos. La guía nacional usa FHIR R4. |
| Gazelle | Plataforma de pruebas de interoperabilidad. Su proxy puede reemplazar a OpenHIM como URL base. |
| Guía nacional | Guía de implementación FHIR de República Dominicana, versión 0.2.2. |
| ID de índice | `DocumentReference.id` en el registro de índices. |
| ID de recuperación (documentId) | Identificador con el que el mediador entrega un documento en ITI-68. |
| ID del Bundle | `Bundle.id` del documento en el repositorio. |
| ID MPI | `Patient.id` del paciente en el MPI. |
| IHE MHD | Perfil IHE Mobile access to Health Documents. Define las transacciones ITI-65, ITI-67 e ITI-68. |
| IPS | International Patient Summary, resumen del paciente: problemas, alergias y medicamentos, y secciones opcionales. LOINC 60591-5. |
| ITI-65 | Transacción IHE para publicar un documento (Provide Document Bundle). |
| ITI-67 | Transacción IHE para buscar los documentos de un paciente (Find Document References). |
| ITI-68 | Transacción IHE para descargar un documento (Retrieve Document). |
| LAB | Informe de laboratorio. LOINC 11502-2. PAIO lo recibe; lo publican los laboratorios. |
| LOINC | Códigos de tipos de documento, secciones y resultados. |
| `$match` | Operación FHIR del MPI que devuelve pacientes parecidos con un puntaje. |
| MPI | Índice Maestro de Pacientes. Servidor FHIR nacional con los datos demográficos de cada persona. |
| OpenHIM | Bus de servicios de la plataforma nacional. Recibe todas las consultas del módulo y entrega el token. |
| OperationOutcome | Recurso FHIR con los problemas de una respuesta: gravedad, código, diagnóstico y expresión. |
| PAIO | Instancia de OpenEMR de la OPS para telesalud. |
| `relatesTo replaces` | Relación de un DocumentReference nuevo con el que reemplaza. |
| sourceId | Código del emisor de cada publicación, en el SubmissionSet. |
| SubmissionSet | Conjunto de envío (recurso List) que acompaña cada publicación ITI-65. |
| Token | Permiso de acceso temporal (máximo 15 minutos) que entrega la plataforma a cambio de las credenciales. |
| UCUM | Códigos de unidades de medida, usados en resultados y signos vitales. |
| `$validate` | Operación FHIR que valida un documento contra los perfiles. |
