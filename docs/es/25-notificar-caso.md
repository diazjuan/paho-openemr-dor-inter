# 25. Notificar caso o cáncer

La tarjeta **Notificar caso o cáncer** de Inicio envía a la plataforma nacional dos documentos
de la guía nacional 0.2.2, con solo los datos que la guía exige:

- **Notificación de caso epidemiológico** (tipo LOINC 68991-9, perfil BundleNotifDO): el
  paciente, el establecimiento y el caso (diagnóstico CIE-10, estado clínico, estado de
  verificación, fecha de registro y, si se conoce, fecha de inicio de síntomas).
- **Registro Nacional de Cáncer** (tipo LOINC 115562-1, perfil BundleOncoDO): el paciente, el
  establecimiento y el cáncer primario (diagnóstico CIE-10, topografía CIE-O-3, estado de
  verificación, fecha de diagnóstico y fecha de registro).

Los dos usan el mismo envío que el IPS (ITI-65). La plataforma los guarda en su propio
repositorio por el tipo de documento. Cada envío es un documento nuevo: no reemplaza a uno
anterior ni a un IPS.

## 25.1 Permisos y auditoría

La pantalla requiere acceso a datos clínicos del paciente (`patients/med`). Cada envío queda en
el historial de publicaciones con su tipo (IPS, ECR u ONCO) y en la auditoría del módulo.

## 25.2 Cómo se usa

1. Abra **Notificar caso o cáncer**, busque el paciente y pulse **Seleccionar**.
2. Elija la pestaña **Notificación de caso epidemiológico** o **Registro Nacional de Cáncer**.
3. En **Diagnóstico de la historia clínica** elija un problema activo con código CIE-10 y pulse
   **Usar este diagnóstico**. En la pestaña de cáncer solo aparecen códigos C00 a C97 y D00 a D09.
   También puede escribir el código y el nombre a mano.
4. Revise el **Estado de verificación** (provisional por defecto en la notificación, confirmado
   en el cáncer) y las fechas. En cáncer escriba la **Topografía CIE-O-3** (por ejemplo C61.9).
5. Pulse **Validar** para ver el resultado del validador nacional y el documento (FHIR JSON).
6. Pulse **Enviar a la plataforma nacional**. El resultado y el historial de ese tipo de
   documento aparecen abajo.

![Notificación de caso](img/25/notificar-caso.png)

![Registro Nacional de Cáncer](img/25/registro-cancer.png)

## 25.3 Qué impide el envío

- El paciente no tiene cédula.
- Falta en Configuración el código de la organización o el código del remitente (sourceId).
- Falta el código CIE-10, el nombre del diagnóstico, la fecha de diagnóstico (cáncer) o la
  topografía CIE-O-3 (cáncer), o la fecha de inicio es posterior a la de registro.

## 25.4 Validador nacional

En el documento de cáncer, el validador de pruebas responde errores del tipo "Unable to expand
ValueSet because CodeSystem could not be found" para CIE-10 y CIE-O-3. El ejemplo oficial de la
guía (BundleOncoDOExample) recibe los mismos errores en ese validador: el validador no tiene
cargadas esas terminologías. La plataforma acepta el envío (HTTP 200).
