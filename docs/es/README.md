# PAIO Interoperabilidad DOR: manual de usuario e instalación

Módulo de OpenEMR (PAIO) para conectar el establecimiento con la plataforma nacional de
interoperabilidad de República Dominicana: OpenHIM, MPI y repositorios de documentos IPS y de
laboratorio.

Todos los datos de las capturas son datos de prueba.

## Manual completo

- [Manual de usuario e instalación](manual-usuario.md): un solo documento con todos los
  capítulos, propósito y arquitectura, requisitos, configuración completa, solución de problemas
  por código HTTP y glosario.
- [Versión Word (estilo OPS/OMS)](manual-usuario.docx), generada desde el manual en Markdown con
  `python3 docs/tools/build_manual_docx.py` (requiere python-docx y Pillow).

## Capítulos

1. [Instalación, menú, Inicio y conexión](01-base.md)
2. [Configuración completa](02-configuracion.md)
3. [Buscar paciente en el MPI por cédula, Importar y Abrir](03-mpi-search.md)
4. [Buscar paciente por nombre, fecha de nacimiento y otros filtros; Posibles coincidencias ($match)](04-mpi-search-filters.md)
5. [Abrir: comparar datos del MPI y de PAIO, «Actualizar datos»](05-demographics.md)
6. [Profesionales](06-profesionales.md)
7. [Códigos ATC y Mapeo ATC](07-atc.md)
8. [Documentos en la red: lista (ITI-67) y Ver documento IPS y LAB (ITI-68)](08-documents.md)
9. [Adjuntar documentos recibidos: aviso de documentos nuevos, «Nuevo», «Adjuntar a la historia», «Ya adjuntado»](09-attach.md)
10. [Publicar IPS: vista previa del IPS, avisos, selector ATC y validación](10-ips.md)
11. [Publicar el IPS (ITI-65), Verificar e historial de publicaciones](11-publish.md)
12. [Secciones opcionales del IPS: inmunizaciones, resultados y signos vitales](12-optional-sections.md)
13. [Republicar el IPS: reemplazar el anterior o solo agregar uno nuevo](13-republish.md)
14. [Adjuntar PDF de la historia al IPS: casilla, lista de PDF, límites y validación](14-attach-pdf-to-ips.md)
15. [Importar elementos de un IPS recibido: revisión, «Ya existe», «Ya importado»](15-import-ips.md)
16. [Instalación en una instancia nueva y réplica en hospital1 a hospital3](16-instalacion.md)
17. [Recorrido completo entre dos establecimientos: publicar, recibir, importar y republicar](17-recorrido.md)
20. [Identificación nacional: la cédula en el campo ss y en ID externo](20-identificacion-nacional.md)
21. [Configuración simplificada: ajustes ocultos, nombre del centro de OpenEMR y código de emisor](21-configuracion-simplificada.md)
25. [Notificar caso o cáncer: notificación epidemiológica y Registro Nacional de Cáncer](25-notificar-caso.md)
