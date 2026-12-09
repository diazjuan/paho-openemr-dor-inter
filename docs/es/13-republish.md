# 13. Republicar el IPS: reemplazar el anterior o solo agregar uno nuevo

## Republicar el IPS

Cuando un profesional publica el IPS de un paciente que PAIO ya publicó antes, el módulo sigue el
ajuste **Comportamiento al republicar**. Cada establecimiento elige la opción según lo que haga la
plataforma nacional (ver 13.3).

Todos los datos de las capturas son datos de prueba (paciente de prueba con cédula 40269418327).

### 13.1 El ajuste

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

### 13.2 Dónde se ve el reemplazo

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

### 13.3 Qué hace la plataforma de República Dominicana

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
