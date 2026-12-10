# paho-openemr-dor-inter
Trabajo de PAIO para República Dominicana

Developed with the assistance of AI.

## Instalación

Módulo de OpenEMR 8.3.0. No modifica archivos de OpenEMR y no requiere SQL manual.

1. Copie o clone esta carpeta en `interface/modules/custom_modules/` de OpenEMR.
2. Cree el archivo de credenciales `dor-inter.env` en la raíz de la instancia (ver abajo).
3. En **Mòdulos > Manejar módulos**: el módulo aparece como Registrado. Pulse **Instalar** y
   luego **Habilitar**.
4. En la Configuración del módulo escriba los datos de este establecimiento (URL base,
   `client_id`, `client_secret` tomados de `dor-inter.env`, nombre del establecimiento,
   identificador de la organización y emisor) y pulse **Probar conexión**.

### Archivo de credenciales `dor-inter.env`

Cada instancia (staging, hospital1, hospital2, hospital3) tiene su propio archivo con las
credenciales que entregan los organizadores para ese establecimiento.

- Nombre exacto: `dor-inter.env`.
- Ubicación: la raíz de la instancia, es decir la carpeta que contiene `docker-compose.yml` y el
  `.env` principal (la misma carpeta que contiene `custom_modules`). No va dentro de la carpeta del
  módulo ni de un repositorio git.

Créelo en esa carpeta con:

```
cd <raíz de la instancia>
cat > dor-inter.env <<'EOF'
# Credenciales de la plataforma nacional (paho-openemr-dor-inter)
# Propias de esta instancia. No subir a git ni compartir.
DOR_BASE_URL=<URL base que indiquen los organizadores>
DOR_CLIENT_ID=<client_id de este establecimiento>
DOR_CLIENT_SECRET=<client_secret de este establecimiento>
EOF
chmod 600 dor-inter.env
```

Reemplace cada valor entre `< >` por el dato real, sin comillas ni espacios alrededor del `=`.
Compruebe que solo el propietario puede leerlo: `ls -l dor-inter.env` debe mostrar `-rw-------`.

El módulo no lee este archivo: las credenciales que usa son las que se guardan en su
Configuración (el `client_secret` queda cifrado en la base de datos). El archivo es la copia de
referencia de las credenciales de la instancia, para completar la Configuración en el paso 4 y
para volver a cargarlas si se reinstala la instancia.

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
