# 14. Adjuntar PDF de la historia al IPS

## Adjuntar PDF de la historia al IPS

En **Publicar IPS** el profesional puede incluir en el IPS uno o más PDF que ya están en los
**Documentos** del paciente en OpenEMR (por ejemplo, un informe de laboratorio guardado desde la
red). Cada PDF elegido viaja dentro del documento como un recurso `Binary` con el perfil nacional
`BinaryDO` (`contentType: application/pdf`, contenido en base64). Todos los PDF quedan en una
sección propia del IPS, con código LOINC `99999-9` y título **Documento PDF**, igual que en los
documentos de laboratorio de la guía.

La decisión es de cada publicación: si la casilla no está marcada, el IPS sale sin PDF.

La guía nacional no define una sección de PDF para el IPS. Se comprobó con el validador de los
organizadores que un IPS con esta sección es aceptado (ver 14.5).

### 14.1 Ajustes

Abra **Inicio > Configuración**, grupo **IPS (resumen del paciente)**.

![Ajustes de PDF en Configuración](img/14-attach-pdf-to-ips/01-configuracion-pdf.png)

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

### 14.2 Marcar la casilla y elegir los PDF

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

### 14.3 Vista previa con la sección PDF

La vista previa muestra al final la sección **Documento PDF** (LOINC `99999-9`), con el nombre,
el tipo, el tamaño y la fecha de cada archivo. **Ver JSON** muestra los recursos `Binary` con el
perfil `BinaryDO`; para no llenar la pantalla, el contenido base64 se muestra recortado, pero el
documento que se envía lleva el archivo completo.

![Sección Documento PDF en la vista previa](img/14-attach-pdf-to-ips/04-vista-previa-seccion-pdf.png)

![Publicar IPS con un PDF adjunto](img/14-attach-pdf-to-ips/05-publicar-ips-con-pdf.png)

**Validar** y **Publicar** usan la misma selección de PDF que muestra la vista previa.

### 14.4 PDF que superan los límites

Si un PDF supera el tamaño por archivo, si la suma supera el límite por publicación, si se
eligieron más PDF de los permitidos, o si el archivo no es un PDF válido, la pantalla muestra un
aviso **Bloquea** y **Publicar** queda desactivado. No se envía nada a la plataforma hasta quitar
el archivo de la selección (o hasta que el administrador cambie el límite).

![PDF que supera el límite por archivo](img/14-attach-pdf-to-ips/07-pdf-supera-limite.png)

Si la casilla está marcada pero no hay ningún PDF elegido, un aviso informa que el IPS se envía
sin PDF.

### 14.5 Validación y publicación

Con un PDF elegido, **Validar** revisa el documento con las reglas locales y con el validador de
los organizadores (`$validate`). Prueba del 8 de diciembre de 2026, paciente de prueba, un PDF de
14 KB: 0 errores; las advertencias son las mismas de un IPS sin PDF (códigos LOINC, CIE-10 y ATC
que el servidor de validación no tiene cargados).
Los mensajes de tipo **Información** «does not match any known slice» sobre el recurso `Binary`
y la sección PDF indican que la guía no tiene un lugar previsto para ellos; no son errores.

![Resultado de Validar con un PDF](img/14-attach-pdf-to-ips/06-validacion-con-pdf.png)

Al publicar, el resultado es el de cualquier IPS (capítulo 11). El IPS recuperado de la red trae la
sección **Documento PDF** y el mismo archivo.

![Resultado de la publicación con PDF](img/14-attach-pdf-to-ips/08-resultado-publicacion-con-pdf.png)

### 14.6 Qué se envía

- Un recurso `Binary` por PDF: perfil `BinaryDO`, `contentType` `application/pdf`,
  `securityContext` que apunta al paciente del documento y el archivo en base64.
- Una sección de la Composition con el código y el título de los ajustes, un texto que lista los
  archivos y una referencia a cada `Binary`.
- Sin casilla marcada, o con el ajuste **Permitir adjuntar PDF a la IPS** desactivado, el IPS no
  lleva ni la sección ni recursos `Binary`.
