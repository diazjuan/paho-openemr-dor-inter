# 17. Recorrido completo entre dos establecimientos

Este capítulo muestra el circuito completo de la Conectatón entre dos instancias de PAIO que usan
la misma plataforma nacional de prueba: buscar al paciente en el MPI, importarlo, ver sus
documentos en la red, adjuntarlos, importar elementos de un IPS, registrar una nueva atención,
republicar el IPS y ver la actualización desde el otro establecimiento.

La prueba se hizo el 9 de diciembre de 2026 (hora UTC) con el paciente de prueba de la plataforma,
cédula 40269418327 (ID del MPI 1674). Todos los datos clínicos son de prueba. Sirve como guía para
que cada hospital repita el recorrido con su propia instancia.

## 17.1 Recorrido completo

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

La instancia B se instaló como indica el capítulo 16: **Instalar**, **Habilitar**, Configuración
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
  resultado del capítulo 13. Por eso B ve los dos IPS de A y debe abrir el más reciente (primera
  fila, fecha más nueva).
- **El ID de recuperación (documentId) aparece después de Verificar.** La respuesta de la
  publicación trae el ID de índice y el ID del Bundle. El documentId se completa al pulsar
  **Verificar**.
- **Medicamentos de la lista sin código.** La lista de medicamentos de OpenEMR no guarda código;
  el módulo agrega el código ATC al publicar (Mapeo ATC). Cuando ese IPS vuelve desde la red, la
  regla «Ya existe» ahora compara por texto con las entradas de la historia que no tienen código
  (capítulo 15). Antes de esta corrección, Losartán y Salbutamol llegaban marcados en A y se
  habrían duplicado.
- **Marcar a propósito un elemento «Ya existe»** lo importa otra vez. Es el comportamiento del
  capítulo 15: la marca avisa, el médico decide.
- **El médico que publica necesita nombre y apellido** en su usuario de OpenEMR. En B, el usuario
  `admin` sin nombre bloqueó la publicación con el aviso «Practitioner.name.given es obligatorio»;
  se corrigió completando el nombre del usuario.
- En una instalación nueva de OpenEMR algunos textos propios de OpenEMR aparecen en inglés (por
  ejemplo «Message Center»). No son textos del módulo.

### Cómo repetir el recorrido

1. Dos instancias con el módulo instalado (capítulo 16), cada una con su nombre de establecimiento,
   identificador de la organización y emisor. Credenciales de cada hospital.
2. En cada instancia, Profesionales con el identificador del médico que publica, y usuario con
   nombre y apellido.
3. Seguir los pasos 1 a 5 con el paciente de prueba que indiquen los organizadores.
4. Publicar solo cuando haga falta: los organizadores pidieron no republicar el mismo documento
   muchas veces con datos distintos.
