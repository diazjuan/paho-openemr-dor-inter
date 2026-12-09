# 5. Abrir: comparar datos del MPI y de PAIO, «Actualizar datos»

Cuando un paciente ya tiene historia clínica en PAIO, el botón **Abrir** de **Buscar paciente
(MPI)** compara primero los datos demográficos del MPI con los de la historia clínica. Si
coinciden, la historia se abre directamente. Si hay diferencias, aparece un panel para elegir qué
datos traer del MPI. Nada cambia en la historia clínica sin la confirmación del usuario.

## 5.1 Permisos y registro

- Requiere acceso a datos demográficos de pacientes (`patients/demo`), igual que la búsqueda.
- **Actualizar datos** solo se acepta desde el formulario del módulo (token CSRF de la sesión).
- Cada comparación y cada actualización queda en la tabla de auditoría del módulo con el
  usuario, la hora, el paciente y el resultado. La actualización registra los nombres de los
  campos cambiados, nunca sus valores.

## 5.2 Qué se compara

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

## 5.3 Sin diferencias

La historia clínica se abre en la pestaña del paciente y el módulo guarda la hora de la
comparación (`last_compared_at` en la tabla `paio_dor_patient_link`).

## 5.4 Con diferencias: el panel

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
(capítulo 20). Si OpenEMR rechaza un valor, aparece «La
historia clínica no se actualizó.» con el detalle y el botón **Abrir sin actualizar**.

## 5.5 Si el MPI no responde

Si la lectura del MPI falla (paciente no encontrado, error de red, credenciales), la historia
clínica se abre igual, sin cambios, con un aviso en español que explica la causa. La falla
queda en la auditoría.

![Aviso cuando el MPI no responde](img/05-demographics/04-aviso-mpi.png)

## 5.6 Configuración

En **Configuración**, grupo **Recepción**, la opción **Comparar datos demográficos al Abrir**
(activada por defecto) controla esta función. Desactivada, **Abrir** abre la historia clínica
sin consultar el MPI.

## 5.7 Problemas frecuentes

| Mensaje | Qué hacer |
| --- | --- |
| «Esta historia clínica no está vinculada al paciente del MPI.» | La cédula o el ID MPI de la historia no corresponde al paciente elegido. Revise la historia y busque de nuevo. |
| «La historia clínica no existe.» | La historia se eliminó después de la búsqueda. Busque de nuevo. |
| «No se pudieron comparar los datos con el MPI.» | Revise la conexión en **Configuración** con **Probar conexión**. La historia se abre sin cambios. |
