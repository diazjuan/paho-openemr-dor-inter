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
Medicamento**. Escriba el código y el nombre exactamente como en el índice ATC. Desde Mapeo ATC
el enlace **Abrir Códigos** lleva a esa pantalla.

## 7.4 Mapeo ATC

Entre en **Módulos > PAIO Interoperabilidad DOR** y pulse la tarjeta **Mapeo ATC**. Solo la ven
los administradores (permiso `admin/super`).

![Mapeo ATC con las filas incluidas en el módulo](img/07-atc/03-mapeo-atc.png)

La parte superior muestra el estado de los ajustes ATC, el número de códigos cargados y la cita
de la fuente. Debajo están el formulario y la tabla.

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

**Filtrar** busca por nombre del medicamento o por código.

La columna **Origen** indica «Incluido en el módulo» para las filas que trae el módulo (nombres de
los ejemplos de la guía) y «Agregado en el establecimiento» para las creadas o editadas en el
sitio. Cada alta, cambio y borrado queda en la auditoría del módulo.

Al actualizar el módulo, una fila incluida en el módulo que se haya borrado vuelve a aparecer. Las
filas editadas se conservan.

## 7.5 Ajustes

En **Configuración**, grupo **Códigos ATC**:

![Ajustes del grupo Códigos ATC](img/07-atc/06-configuracion-atc.png)

| Ajuste | Valor por defecto | Significado |
| --- | --- | --- |
| Tipo de código ATC en el formulario de medicamentos | Activado | Muestra u oculta el tipo ATC Medicamento en el selector de códigos. El cambio se aplica al abrir cualquier página del módulo (al guardar Configuración ya queda aplicado). Si se cambia en Administrativo > Globales, se aplica al abrir el módulo. |
| Medicamento sin código ATC | Bloquear la publicación hasta elegir un código ATC | Qué hace la vista previa de publicación del IPS con un medicamento sin código ATC ni fila en Mapeo ATC. La otra opción es «Enviar el medicamento como texto sin código». |
| Sistema de códigos ATC | `http://www.whocc.no/atc` | URI del sistema que se envía con cada código. Es la de la guía nacional; cámbiela solo si la plataforma lo pide. |

## 7.6 Problemas frecuentes

| Síntoma | Causa y solución |
| --- | --- |
| «ATC Medicamento» no aparece en el selector | El ajuste «Tipo de código ATC en el formulario de medicamentos» está desactivado, o se cambió en Globales y aún no se abrió el módulo. Abra Mapeo ATC una vez. |
| Mapeo ATC muestra «Tipo de código ATC no instalado» | Las instrucciones SQL del módulo no se aplicaron. Abra cualquier página del módulo o reinstale desde Módulos > Manejar módulos. |
| Falta un código en el selector | Solo vienen los códigos de la guía. Agréguelo en Administrativo > Codificación > Códigos (7.3). |
