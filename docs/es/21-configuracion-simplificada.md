# 21. Configuración simplificada

El 8 de diciembre de 2026 el responsable del proyecto revisó la página **Configuración** y pidió
dejar solo lo que un establecimiento revisa o completa. Este capítulo resume el cambio. La
descripción completa de cada ajuste está en el capítulo 2.

Todos los datos de las capturas son datos de prueba. El `client_id` de las capturas se
reemplazó por `id-de-ejemplo` solo en la pantalla.

## 21.1 Qué se ve ahora

Siete grupos: General, Conexión, Institución, Paciente, Identidad del profesional, IPS (resumen
del paciente) y Recepción. Los grupos **Códigos ATC** y **Búsqueda en el MPI** ya no aparecen,
porque todos sus ajustes siguen la guía.

![Configuración simplificada](img/21-configuracion/01-configuracion.png)

| Grupo | Ajustes visibles |
| --- | --- |
| General | Etiqueta del menú, Conservación de la auditoría (días) |
| Conexión | URL base, client_id, client_secret, Tiempo máximo de conexión, Tiempo máximo de respuesta, botón **Probar conexión** |
| Institución | Nombre del país, Valor del identificador de la organización, Valor del emisor (sourceId) |
| Paciente | Tipo de identificador del paciente |
| Identidad del profesional | Sistemas del identificador para CED, PAS y EX, Especialidad por defecto, Autor por defecto en Publicar IPS, botón **Abrir Profesionales** |
| IPS (resumen del paciente) | Perfil de la Composition, Base canónica de los perfiles, las tres casillas «Incluir la sección ...», Base de perfiles IPS de las secciones opcionales, Origen de los medicamentos, Permitir adjuntar PDF a la IPS, Comportamiento al republicar |
| Recepción | Tipos de documento listados, Importar signos vitales de un IPS recibido (issue 23) |

Se acortaron las ayudas: la URL base dice solo «Proxy Gazelle de la plataforma nacional, la misma
para todos los hospitales.» y el valor del identificador de la organización «Código de este establecimiento.». Los
sistemas de identificador del profesional y la mayoría de los ajustes del grupo IPS ya no llevan
texto de ayuda; la especialidad por defecto conserva el suyo.

![Grupo Conexión](img/21-configuracion/grupo-connection.png)

![Grupo Institución](img/21-configuracion/grupo-institution.png)

![Grupo IPS](img/21-configuracion/grupo-ips.png)

## 21.2 Los ajustes ocultos siguen funcionando

Ocultar un ajuste no lo borra:

- Conserva el valor guardado o, si nunca se guardó, el valor de la guía.
- **Guardar** no lo cambia. Una casilla oculta no se apaga al guardar.
- **Restaurar valores por defecto** de un grupo solo cambia los ajustes visibles de ese grupo.

Se comprobó en la instancia local: con dos casillas ocultas en un valor distinto del de la guía,
Guardar y Restaurar (General, Paciente, Identidad del profesional, IPS y Recepción) dejaron sin
cambio los ajustes ocultos.

![Configuración guardada](img/21-configuracion/07-guardado.png)

![Grupo General restaurado](img/21-configuracion/08-restaurado.png)

Si un establecimiento necesita cambiar un ajuste oculto, lo hace el responsable técnico (manual
técnico del módulo).

Las reglas de validación no cambiaron. Si un ajuste oculto tiene un valor no válido (por ejemplo,
mal escrito fuera de esta página), **Guardar** no guarda nada y el aviso rojo lo nombra.

## 21.3 Nombre del establecimiento desde OpenEMR

El nombre del establecimiento ya no se escribe en Configuración. El módulo usa el nombre del centro
de **Administrativo > Clínica > Centros**: el marcado como entidad comercial principal o, si no hay,
el primer centro activo. En la instancia local es «Clínica PAIO». Ese nombre aparece en el título
de Inicio, como `Organization.name` de la IPS y en los documentos publicados.

![Inicio: Establecimiento Clínica PAIO](img/21-configuracion/03-inicio.png)

![Vista previa de la IPS: Organization con name «Clínica PAIO»](img/21-configuracion/04-vista-previa-ips.png)

## 21.4 Código de emisor (sourceId)

El valor del emisor (sourceId) se muestra en el grupo Institución, después del valor del
identificador de la organización, sin texto de ayuda. Cada establecimiento completa el suyo ahí
antes de publicar. Si falta, Publicar IPS muestra el aviso del emisor con el enlace **Abrir
Configuración** y no publica.

## 21.5 Probar conexión

**Probar conexión** sigue en el grupo Conexión y usa los valores guardados, incluidas las rutas
ocultas.

![Probar conexión correcta](img/21-configuracion/02-probar-conexion.png)

Mapeo ATC y Profesionales siguen abriendo como antes.
