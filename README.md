# paho-openemr-dor-inter
Trabajo de PAIO para República Dominicana

Developed with the assistance of AI.

## Instalación

Módulo de OpenEMR 8.3.0. No modifica archivos de OpenEMR y no requiere SQL manual.

1. Copie o clone esta carpeta en `interface/modules/custom_modules/` de OpenEMR.
2. En **Mòdulos > Manejar módulos**: el módulo aparece como Registrado. Pulse **Instalar** y
   luego **Habilitar**.
3. En la Configuración del módulo escriba los datos de este establecimiento (URL base,
   `client_id`, `client_secret`, nombre del establecimiento, identificador de la organización y
   emisor) y pulse **Probar conexión**.

Desactivar, anular el registro y reinstalar conservan todas las tablas y la configuración.
Manual completo en [docs/es/manual-usuario.md](docs/es/manual-usuario.md) (versión Word:
[docs/es/manual-usuario.docx](docs/es/manual-usuario.docx)); índice de capítulos en
[docs/es/README.md](docs/es/README.md); instalación y réplica en
[docs/es/16-instalacion.md](docs/es/16-instalacion.md).

## Permisos de custom_modules al recrear el contenedor Docker

El arranque de la imagen `openemr/openemr` puede dejar los archivos de OpenEMR en solo lectura
(carpetas 500, archivos 400) cada vez que el contenedor se crea de nuevo (`docker compose up -d`
con cambios, `--force-recreate`, `down` y `up`). Si `custom_modules` está montada desde el
servidor, el cambio alcanza a este módulo y `git pull` falla. `docker compose restart` no lo
provoca.

Antes de recrear el contenedor, en la carpeta que contiene `custom_modules`:

```
# Linux (en macOS: stat -f '%Lp %N')
find custom_modules -exec stat -c '%a %n' {} + > permisos-custom_modules.txt
```

Después, cuando OpenEMR responda, restaure carpetas y luego archivos:

```
bash -c '
sort -k2 permisos-custom_modules.txt | while read -r modo ruta; do [ -d "$ruta" ] && chmod "$modo" "$ruta"; done
while read -r modo ruta; do [ -f "$ruta" ] && chmod "$modo" "$ruta"; done < permisos-custom_modules.txt
'
```

Detalle y comprobación en [docs/es/16-instalacion.md](docs/es/16-instalacion.md), apartado 16.9.
