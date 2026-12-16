# 15. Importar elementos de un IPS recibido

Desde **Documentos en la red**, un IPS (resumen del paciente) publicado por otro establecimiento
se puede revisar elemento por elemento y traer a la historia clínica de PAIO: problemas, alergias
y medicamentos. Solo se importa lo que el médico marca y confirma.

## 15.1 Permisos y auditoría

La pantalla requiere acceso a datos clínicos del paciente (`patients/med`). Cada confirmación
queda en la auditoría del módulo con el usuario, la hora, el paciente, el documento y la
cantidad de elementos creados por tipo. Los rechazos (paciente distinto, nada marcado, opción
desactivada) también quedan registrados.

## 15.2 Cómo se abre

1. Abra **Documentos en la red** (capítulo 8), elija el paciente y pulse **Buscar documentos**.
2. En una fila de tipo **Resumen del paciente (IPS)** pulse **Importar elementos**.

El botón aparece solo en los documentos IPS y solo cuando la opción **Permitir importar
elementos de la IPS** está activada en Configuración, grupo Recepción (activada por defecto).
Los informes de laboratorio no tienen este botón.

![Lista con el botón Importar elementos](img/15-import-ips/01-lista-importar.png)

## 15.3 Pantalla de revisión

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
| **Ya existe** | La historia ya tiene un elemento equivalente del mismo tipo (ver 15.6). | Sin marcar; se puede marcar si se quiere igual |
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

## 15.4 Resultado

Al confirmar, el módulo crea un elemento en la historia por cada casilla marcada, con el
servicio de OpenEMR que usa la pantalla de Problemas (lista de problemas, alergias o
medicamentos):

- Título y código del documento.
- Fecha de inicio (y de fin cuando el documento la trae).
- Comentario: «Importado del IPS de {organización}, fecha del documento {fecha}. Estado en el
  documento: {estado}.»
- Verificación: un diagnóstico provisional o diferencial (sospecha) muestra su estado de
  verificación en la revisión y se guarda como «No confirmado», porque OpenEMR no tiene esas
  opciones. El comentario conserva el estado original: «Estado de verificación en el documento:
  Provisional.»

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

## 15.5 Paciente distinto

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

Los errores de conexión con la plataforma se muestran igual que en **Ver documento** (capítulo 8).

## 15.6 Configuración

Grupo **Recepción** de Configuración:

| Opción | Valor por defecto | Efecto |
| --- | --- | --- |
| Permitir importar elementos de la IPS | Activado | Muestra el botón **Importar elementos** y permite la pantalla. Apagada, el botón no aparece y la pantalla responde con el aviso de opción desactivada. |
| Regla para elementos que ya están en la historia | Mismo código; mismo texto cuando el elemento o la entrada de la historia no tiene código | Decide la marca **Ya existe**. |
| Importar signos vitales de un IPS recibido | Desactivado | Agrega los signos vitales del documento a la pantalla de revisión (ver 15.7). |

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

## 15.7 Signos vitales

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
