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

![Pantalla Profesionales con los médicos de prueba](img/06-profesionales/01-lista.png)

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
