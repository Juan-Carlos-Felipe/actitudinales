@echo off
chcp 65001 >nul
echo ========================================
echo   CORRIGIENDO INCLUSIONES DEL WALKTHROUGH
echo ========================================

REM Crear copia de seguridad de footer.php
echo Creando copia de seguridad de footer.php...
if exist "public\includes\footer.php" (
    copy "public\includes\footer.php" "public\includes\footer_backup.php" >nul
    echo ✓ Copia de seguridad de footer.php creada
)

REM Verificar si walkthrough.js ya está incluido en footer.php
findstr /C:"walkthrough.js" "public\includes\footer.php" >nul
if %errorlevel% equ 0 (
    echo ✓ walkthrough.js ya está incluido en footer.php
) else (
    echo Agregando walkthrough.js a footer.php...
    
    REM Crear archivo temporal con el contenido modificado
    (
        echo ^<!-- Required Js --^>
        echo ^<script src="../assets/js/vendor-all.min.js"^>^</script^>
        echo ^<script src="../assets/js/plugins/bootstrap.min.js"^>^</script^>
        echo ^<script src="../assets/js/ripple.js"^>^</script^>
        echo ^<script src="../assets/js/pcoded.min.js"^>^</script^>
        echo ^<script src="https://code.jquery.com/jquery-3.6.0.min.js"^>^</script^>
        echo ^<script src="../assets/js/plugins/bootstrap.min.js"^>^</script^>
        echo ^<script src="../assets/js/perfil.js"^>^</script^>
        echo ^<!-- Walkthrough JavaScript --^>
        echo ^<script src="assets/js/walkthrough.js"^>^</script^>
        echo.
    ) > temp_footer_start.txt
    
    REM Obtener el resto del archivo después de la línea 8
    more +9 "public\includes\footer.php" >> temp_footer_start.txt
    
    REM Reemplazar el archivo original
    move temp_footer_start.txt "public\includes\footer.php"
    echo ✓ walkthrough.js agregado a footer.php
)

REM Verificar si walkthrough.css está incluido en header.php
findstr /C:"walkthrough.css" "public\includes\header.php" >nul
if %errorlevel% equ 0 (
    echo ✓ walkthrough.css ya está incluido en header.php
) else (
    echo ✗ walkthrough.css NO está incluido en header.php
    echo   Necesitas agregar manualmente: ^<link rel="stylesheet" href="assets/css/walkthrough.css"^>
)

echo.
echo ========================================
echo   VERIFICACIÓN DE ARCHIVOS
echo ========================================

if exist "public\assets\css\walkthrough.css" (
    echo ✓ walkthrough.css existe
) else (
    echo ✗ walkthrough.css NO existe
)

if exist "public\assets\js\walkthrough.js" (
    echo ✓ walkthrough.js existe
) else (
    echo ✗ walkthrough.js NO existe
)

echo.
echo ========================================
echo   CORRECCIÓN COMPLETADA
echo ========================================
echo.
echo 🔧 Cambios realizados:
echo   ✓ Inclusión de walkthrough.js en footer.php
echo   ✓ Verificación de archivos CSS y JS
echo.
echo 🚀 Próximos pasos:
echo   1. Actualiza tu navegador (Ctrl+F5)
echo   2. Abre dashboard.php
echo   3. El walkthrough debería funcionar correctamente
echo.
echo 💡 Si persiste el error:
echo   - Verifica la consola del navegador (F12)
echo   - Asegúrate de que no hay errores de JavaScript
echo   - Comprueba que los archivos se cargan correctamente
echo.
pause