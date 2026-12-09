# 16. Instalación en una instancia nueva y réplica en hospital1 a hospital3

Este capítulo explica cómo instalar el módulo en un OpenEMR 8.3.0 recién creado y cómo repetir
la instalación en cada establecimiento (`hospital1`, `hospital2`, `hospital3`). Todos los pasos se
probaron el 8 de diciembre de 2026 en una instancia limpia, separada de la instancia de
desarrollo: OpenEMR 8.3.0 y MariaDB 11.8, con sus propios puertos y volúmenes. Las capturas son
de esa instancia.

No se modifica ningún archivo de OpenEMR. No se ejecuta SQL a mano: el módulo crea sus tablas y
datos al instalarlo desde **Manejar módulos**.

## 16.1 Lo que cambia en cada establecimiento

Nada propio de un establecimiento está escrito en el código. Cada instancia guarda sus valores en
la Configuración del módulo (base de datos de esa instancia).

| Dato | Dónde se indica | hospital1 | hospital2 | hospital3 |
| --- | --- | --- | --- | --- |
| URL de OpenEMR | servidor web de la instancia | `hospital1.telehealth-paho.org` | `hospital2.telehealth-paho.org` | `hospital3.telehealth-paho.org` |
| URL base de la plataforma | Configuración > Conexión > URL base | la que indiquen los organizadores (prueba: `https://169.58.127.30:5000`) | igual | igual |
| `client_id` y `client_secret` | Configuración > Conexión | los del hospital1 | los del hospital2 | los del hospital3 |
| Valor del identificador de la organización | Configuración > Institución | código del hospital1 | código del hospital2 | código del hospital3 |
| Valor del emisor (sourceId) | Configuración > Institución | código del hospital1 | código del hospital2 | código del hospital3 |
| Nombre del centro en OpenEMR (nombre del establecimiento en Inicio y en los documentos) | Administrativo > Clínica > Centros | nombre del hospital1 | nombre del hospital2 | nombre del hospital3 |
| Datos de cada profesional | Profesionales (capítulo 6) | médicos del hospital1 | médicos del hospital2 | médicos del hospital3 |

Las credenciales las entregan los organizadores, una pareja por establecimiento. No las copie de
otra instancia, no las escriba en archivos del repositorio ni en documentos y no las envíe por
correo sin cifrar. El `client_secret` se guarda cifrado en la base de datos y la pantalla nunca lo
muestra.

## 16.2 Requisitos

- OpenEMR 8.3.0 instalado y funcionando, con un usuario administrador.
- Idioma por defecto Español (Latinoamérica): **Administrativo > Config > Lugar > Idioma por
  defecto**. Así lo tiene cada instancia de PAIO.
- Acceso de red desde el servidor de OpenEMR hasta la URL base de la plataforma.
- `git` en el servidor, o una copia de la carpeta del módulo.

## 16.3 Copiar el módulo

En el servidor, dentro de la carpeta `interface/modules/custom_modules/` de OpenEMR (en Docker,
la carpeta del servidor montada en esa ruta):

```
cd <carpeta custom_modules>
git clone --branch main <URL del repositorio paho-openemr-dor-inter> paho-openemr-dor-inter
```

El nombre de la carpeta puede ser otro: el módulo calcula sus rutas a partir de la carpeta en la
que está.

## 16.4 Registrar, instalar y activar

Entre en **Mòdulos > Manejar módulos** con un usuario administrador.

1. **Registrar.** OpenEMR 8.3.0 registra solo los módulos nuevos al abrir esta página. El módulo
   aparece como **PAIO Interoperabilidad DOR** con estado **Registrado** y el botón **Instalar**.

   ![Módulo registrado](img/16-instalacion/01-registrado.png)

2. **Instalar.** Pulse **Instalar** y espere el mensaje «Exito». El estado pasa a **Inactivo**, la
   columna Release muestra la versión del módulo y aparece el botón **Habilitar**.

   ![Módulo instalado, inactivo](img/16-instalacion/02-instalado.png)

3. **Activar.** Pulse **Habilitar**. El estado pasa a **Activo**, aparece el botón **Disable** y el
   engranaje de la columna Configuración, que abre la Configuración del módulo.

   ![Módulo activo](img/16-instalacion/03-activo.png)

Recargue OpenEMR. El menú **Mòdulos** muestra la entrada **PAIO Interoperabilidad DOR**.

## 16.5 Qué crea la instalación

| Elemento | Resultado en la instancia limpia |
| --- | --- |
| Tablas del módulo (prefijo `paio_dor_`) | 10: `paio_dor_atc_map`, `paio_dor_attachment`, `paio_dor_audit`, `paio_dor_care_start`, `paio_dor_document_seen`, `paio_dor_import_item`, `paio_dor_patient_link`, `paio_dor_practitioner`, `paio_dor_publication`, `paio_dor_translation` |
| Tipo de código ATC | 1 fila `ATC` en `code_types` |
| Códigos ATC de la guía | 7 filas en `codes` (R03AC02, N02BE01, C09CA01, A10BA02, A07CA, L02BA01, J01CA04) |
| Mapeo nombre de medicamento a ATC | 10 filas `curated` en `paio_dor_atc_map` |
| Categoría de Documentos | 1 categoría «Red Nacional» |
| Traducciones al español | 1505 textos registrados en `paio_dor_translation` |
| Ajustes | 62 ajustes en 9 grupos, todos con el valor por defecto de la guía |
| Datos de prueba de Profesionales | solo para los usuarios `opsdoc01` a `opsdoc10` que existan en la instancia; en una instancia sin esos usuarios no se crea ninguna fila |

Los valores por defecto de los ajustes están en el módulo, no en la base de datos. Una instancia
nueva funciona con ellos hasta que el administrador guarda la Configuración; desde ese momento
los valores guardados son los de esa instancia.

## 16.6 Primera Configuración

Abra la Configuración con el engranaje de Manejar módulos o con la tarjeta **Configuración** de
Inicio. La primera vez todos los campos tienen el valor por defecto.

![Configuración recién instalada](img/16-instalacion/04-configuracion-inicial.png)

Complete solo los datos del establecimiento (tabla de 16.1):

1. **Conexión**: URL base, `client_id` y `client_secret`.
2. **Institución**: Valor del identificador de la organización y Valor del emisor (sourceId). El
   nombre del establecimiento se toma del centro de OpenEMR (capítulo 21).
3. Pulse **Guardar** al final de la página. Debe aparecer «Configuración guardada.».
4. Pulse **Probar conexión** en el grupo Conexión. Con las credenciales correctas aparece
   «Conexión OK» y el tiempo de cada paso.

![Probar conexión correcta en la instancia limpia](img/16-instalacion/05-probar-conexion-ok.png)

Inicio muestra el país, el establecimiento y el indicador de conexión en verde.

![Inicio de la instancia limpia](img/16-instalacion/06-inicio.png)

Después registre los datos de cada profesional en **Profesionales** (capítulo 6) y revise los demás
grupos de la Configuración (capítulo 2) solo si el establecimiento necesita otro valor.

## 16.7 Comprobar la instalación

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

## 16.8 Desactivar, anular el registro, reinstalar y actualizar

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

## 16.9 Permisos de la carpeta custom_modules al recrear el contenedor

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

## 16.10 Lista de comprobación para hospital1, hospital2 y hospital3

1. Idioma por defecto Español (Latinoamérica) y nombre del centro en Administrativo > Clínica >
   Centros.
2. Copiar el módulo en `custom_modules` (16.3).
3. Manejar módulos: Registrado, **Instalar**, **Habilitar** (16.4).
4. Configuración: URL base, `client_id`, `client_secret`, Valor del identificador de la
   organización y Valor del emisor (sourceId). **Guardar** (16.6).
5. **Probar conexión**: «Conexión OK».
6. Profesionales: identificador y especialidad de cada médico que publica (capítulo 6).
7. Consulta de 16.7: 10 tablas, tipo ATC, 7 códigos, categoría Red Nacional.
8. En Docker: guardar los permisos de `custom_modules` antes de cualquier recreación del
   contenedor y restaurarlos después (16.9).

## 16.11 Cómo se hizo la prueba en una instancia limpia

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
