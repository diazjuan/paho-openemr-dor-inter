# 20. Identificación nacional: la cédula en el campo ss y en ID externo

La cédula del paciente se guarda en el campo `ss` de OpenEMR. OpenEMR llama a ese campo «S.S.»
(número de seguro social). El módulo lo muestra como **Identificación nacional** en español y
**National ID** en inglés, y copia la cédula también en **Identificador externo** (`pubpid`), el
número que OpenEMR muestra junto al nombre del paciente en el encabezado de la historia.

No se cambia ningún archivo de OpenEMR. Los títulos son datos, los mismos que se editan en
**Administrativo > Formularios > Disposición** y en **Administrativo > Formularios > Listas**.

## 20.1 Qué cambia en la pantalla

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

## 20.2 Ajustes

En **Configuración**, grupo **Paciente**:

![Grupo Paciente con los ajustes de la identificación nacional](img/20-national-id/03-ajustes-paciente.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Campo de OpenEMR que guarda la cédula | Dónde lee y escribe el módulo la cédula: **Identificación nacional (ss)**, campo ID externo (`pubpid`) o solo la tabla del módulo. | Identificación nacional (ss) | Si el campo `ss` ya se usa para otro dato en el establecimiento. |
| Copiar la cédula también en ID externo | Importar y «Actualizar datos» escriben la cédula también en Identificador externo (`pubpid`). Al buscar una historia por cédula también se mira ese campo. Aplica cuando el campo de la cédula es Identificación nacional (ss). | Activado | Desactívelo si el establecimiento usa el Identificador externo para su propio número de historia. |
| Etiqueta del campo ss en Datos demográficos | Título del campo `ss` en Datos demográficos y de su columna en el Localizador. «National ID» se muestra como «Identificación nacional» en español. | National ID | Si el país usa otro nombre para su documento de identidad, por ejemplo «DNI» o «CURP». Vacío no cambia nada. |

### Cuándo se aplica la etiqueta

- Al instalar, habilitar o actualizar el módulo, y al guardar la Configuración cuando cambia uno
  de estos ajustes.
- Solo si el título sigue siendo el de OpenEMR («S.S.» en Datos demográficos, «SSN» en el
  Localizador) o el último valor que puso el módulo. Un título que el establecimiento cambió en el
  menú Administrativo se conserva.
- Un texto distinto de «National ID» se muestra tal como se escribe, en todos los idiomas.

### Volver al título «S.S.»

Desactivar el módulo no cambia los títulos. Para volver al título de OpenEMR:

1. Deje vacío el ajuste **Etiqueta del campo ss en Datos demográficos** y guarde, así el módulo
   no lo vuelve a cambiar.
2. En **Administrativo > Formularios > Disposición**, formulario **Datos demográficos**, grupo
   **Quién**, campo `ss`: escriba `S.S.` en la etiqueta y guarde.
3. En **Administrativo > Formularios > Listas**, lista **Columnas Lista de Pacientes**, opción `ss`:
   escriba `SSN` en el título y guarde.

## 20.3 Importar

Con la copia activada, Importar guarda la cédula en **Identificación nacional** y en
**Identificador externo**. La confirmación lo indica:

![Confirmación de la importación: la cédula va a los dos campos](img/20-national-id/04-confirmar-importacion.png)

![Historia importada: cédula en el encabezado, en Identificación nacional y en Identificador externo](img/20-national-id/05-historia-importada.png)

Con la copia desactivada, Identificador externo queda con el valor que pone OpenEMR (el número de
la historia).

Una búsqueda posterior de la misma cédula muestra **Abrir** con la misma historia; no se crea
otra.

![Segunda búsqueda: Abrir la misma historia](img/20-national-id/06-resultados-abrir.png)

## 20.4 Actualizar datos

Con la copia activada, **Actualizar datos** (capítulo 5) también escribe la cédula del MPI en
Identificación nacional e Identificador externo cuando falta o es distinta. Se escribe junto con
los campos marcados; si no se marca ningún campo, no se escribe nada.

## 20.5 Historias importadas antes de este cambio

Al activar la copia (o al instalar con la copia activada), el módulo copia la cédula en
Identificador externo de las historias **importadas desde el MPI** cuyo Identificador externo
todavía es el número de historia que puso OpenEMR. Un Identificador externo escrito por el
establecimiento no se cambia. Cada copia queda en la auditoría del módulo
(`national_id_apply`).

Las historias creadas a mano no se cambian solas. Para copiar la cédula en una de ellas, abra
**Datos demográficos**, pulse editar y escriba la cédula en **Identificador externo**.

## 20.6 Dónde sigue apareciendo «S.S.» o «SS»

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

## 20.7 Datos de prueba

- Cédula `00019980317` (historia 102, creada a mano): la cédula se copió en Identificador
  externo. La vista previa del IPS sigue mostrando el identificador `CED`.
- Cédula `40269418327` (ID MPI 1674): se importó para las capturas y luego se borró la historia
  con todos sus datos. Los registros de auditoría se conservan.

Ninguno corresponde a una persona real.
