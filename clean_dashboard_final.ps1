# Script para limpiar dashboard.php definitivamente
$originalFile = "c:\xampp\htdocs\actitudinales\public\dashboard.php"
$backupFile = "c:\xampp\htdocs\actitudinales\public\dashboard_backup_final.php"

# Crear copia de seguridad
Copy-Item $originalFile $backupFile
Write-Host "Copia de seguridad creada: $backupFile"

# Leer las primeras 624 líneas (contenido válido hasta footer.php)
$validContent = Get-Content $originalFile -TotalCount 624

# Sobrescribir el archivo con solo el contenido válido
$validContent | Set-Content $originalFile -Encoding UTF8

Write-Host "dashboard.php limpiado exitosamente"
Write-Host "Eliminado código CSS mal posicionado"
Write-Host "El archivo ahora termina correctamente en la línea 624"