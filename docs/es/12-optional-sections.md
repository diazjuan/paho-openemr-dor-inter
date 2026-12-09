# 12. Secciones opcionales del IPS

## Secciones opcionales del IPS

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

### 12.1 Activar las secciones

1. Abra **Inicio > Configuración** y vaya al grupo **IPS (resumen del paciente)**.
2. Marque las secciones que quiere enviar:
   - **Incluir la sección de inmunizaciones**
   - **Incluir la sección de resultados**
   - **Incluir la sección de signos vitales**
3. Revise los ajustes que acompañan a estas secciones y pulse **Guardar**.

![Ajustes de las secciones opcionales en Configuración](img/12-optional-sections/01-configuracion-secciones-opcionales.png)

| Ajuste | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| Incluir la sección de inmunizaciones | No | Agrega la sección Inmunizaciones |
| Incluir la sección de resultados | No | Agrega la sección Resultados |
| Incluir la sección de signos vitales | No | Agrega la sección Signos vitales |
| Base de perfiles IPS de las secciones opcionales | `http://hl7.org/fhir/uv/ips/StructureDefinition` | Prefijo de `meta.profile` de Immunization y de las Observation de resultados. Cámbielo solo si una nueva versión de la guía usa otros perfiles |
| Registros de signos vitales enviados | 1 | Cuántos formularios de signos vitales, los más recientes, se envían (1 a 20) |
| Resultados enviados | 20 | Cuántos resultados, los más recientes, se envían como máximo (1 a 100) |

Con las tres secciones desactivadas el documento es exactamente el mismo que sin esta función.

### 12.2 Qué se ve en Publicar IPS

En **Publicar IPS**, debajo del nombre del paciente, la línea de configuración indica
**Secciones opcionales**: «Ninguna (guía)» o la lista de las que están activas. Cada sección
opcional aparece después de las tres obligatorias, con la etiqueta **Sección opcional** y las
columnas Descripción, Código, Valor (o Lote en inmunizaciones) y Fecha.

![Vista previa con las tres secciones opcionales](img/12-optional-sections/02-vista-previa-secciones-opcionales.png)

Si una sección está activa pero el paciente no tiene registros, la vista previa lo indica con
«Sin registros. La sección opcional no se envía.» y el documento no lleva esa sección (en el IPS
estas secciones son opcionales).

#### Inmunizaciones

![Sección Inmunizaciones](img/12-optional-sections/03-inmunizaciones.png)

- Se envían las vacunas aplicadas (estado «completed» o vacío, y «Partially Administered»).
  No se envían las rechazadas, las no aplicadas ni las marcadas como registradas por error.
- El código de la vacuna va con el sistema CVX (`http://hl7.org/fhir/sid/cvx`) y el nombre de la
  vacuna como texto. También se envían la fecha de aplicación, el lote y la nota.

#### Resultados

![Sección Resultados](img/12-optional-sections/04-resultados.png)

- Se envían los resultados con estado final, preliminar o corregido (o sin estado) de las órdenes
  de procedimiento activas del paciente. No se envían los cancelados ni los marcados con error.
- Si el código del resultado es un código LOINC (por ejemplo `718-7`), va como coding LOINC. Si no,
  el resultado viaja solo con su nombre como texto.
- Un valor numérico se envía como cantidad con su unidad (UCUM cuando la unidad tiene forma de
  código UCUM, por ejemplo `g/dL`). Un valor no numérico («Positivo») se envía como texto.
- También se envían el rango de referencia, la interpretación (normal, anormal, alto, bajo) y la
  organización como responsable del resultado (el perfil IPS lo exige).

#### Signos vitales

![Sección Signos vitales](img/12-optional-sections/05-signos-vitales.png)

- Se envía una Observation por cada valor registrado en el formulario de signos vitales: presión
  arterial (sistólica y diastólica), frecuencia cardiaca, frecuencia respiratoria, temperatura,
  saturación de oxígeno, peso, talla, índice de masa corporal y perímetro cefálico. Los valores en
  cero o vacíos no se envían.
- OpenEMR guarda peso, talla y temperatura en libras, pulgadas y grados Fahrenheit. El módulo los
  convierte a las unidades UCUM de los perfiles de FHIR: `kg`, `cm` y `Cel`.

### 12.3 Validación

**Validar** aplica también las reglas locales a los recursos de las secciones opcionales: estado,
código, paciente, fecha, responsable de los resultados y unidad UCUM de los signos vitales. Con el
validador remoto configurado, el documento se envía completo a `$validate`.

![Validación con las secciones opcionales](img/12-optional-sections/06-validacion.png)

Con los datos de prueba, el validador de los organizadores responde sin errores. Los avisos son de
terminología: ese servidor no tiene cargados LOINC, CIE-10, ATC ni CVX.

### 12.4 Problemas frecuentes

| Situación | Qué hacer |
| --- | --- |
| La sección está activa pero no aparece en el documento | El paciente no tiene registros que cumplan las reglas de 12.2. Revise la vacuna, el resultado o el formulario de signos vitales en la historia |
| Un resultado aparece sin código LOINC | El resultado no tiene un código LOINC en OpenEMR. Se envía con su nombre como texto, lo que el perfil IPS permite |
| El validador remoto rechaza una unidad de un resultado | La unidad registrada no es un código UCUM válido. Corrija la unidad del resultado en OpenEMR |
| Los organizadores piden volver al contenido de la guía | Desmarque las tres casillas y pulse **Guardar**, o use **Restaurar valores por defecto** del grupo IPS |
