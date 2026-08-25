# Script para corregir la inclusión del walkthrough.js
$footerFile = "public\includes\footer.php"
$headerFile = "public\includes\header.php"

Write-Host "Corrigiendo inclusiones del walkthrough..." -ForegroundColor Green

# Verificar si walkthrough.js ya está incluido en footer.php
$footerContent = Get-Content $footerFile -Raw
if ($footerContent -notmatch "walkthrough\.js") {
    Write-Host "Agregando walkthrough.js a footer.php..." -ForegroundColor Yellow
    
    # Leer el contenido actual
    $lines = Get-Content $footerFile
    
    # Encontrar la línea donde agregar el script
    $insertIndex = -1
    for ($i = 0; $i -lt $lines.Length; $i++) {
        if ($lines[$i] -match "perfil\.js") {
            $insertIndex = $i + 1
            break
        }
    }
    
    if ($insertIndex -gt 0) {
        # Insertar la nueva línea
        $newLines = @()
        $newLines += $lines[0..($insertIndex-1)]
        $newLines += "<!-- Walkthrough JavaScript -->"
        $newLines += '<script src="assets/js/walkthrough.js"></script>'
        $newLines += $lines[$insertIndex..($lines.Length-1)]
        
        # Escribir el archivo modificado
        $newLines | Set-Content $footerFile -Encoding UTF8
        Write-Host "✓ walkthrough.js agregado exitosamente" -ForegroundColor Green
    }
} else {
    Write-Host "✓ walkthrough.js ya está incluido" -ForegroundColor Green
}

# Verificar si walkthrough.css está incluido en header.php
$headerContent = Get-Content $headerFile -Raw
if ($headerContent -notmatch "walkthrough\.css") {
    Write-Host "✗ walkthrough.css NO está incluido en header.php" -ForegroundColor Red
    Write-Host "Agregando walkthrough.css a header.php..." -ForegroundColor Yellow
    
    # Leer el contenido actual
    $lines = Get-Content $headerFile
    
    # Encontrar la línea donde agregar el CSS
    $insertIndex = -1
    for ($i = 0; $i -lt $lines.Length; $i++) {
        if ($lines[$i] -match "fontawesome.*css") {
            $insertIndex = $i + 1
            break
        }
    }
    
    if ($insertIndex -gt 0) {
        # Insertar la nueva línea
        $newLines = @()
        $newLines += $lines[0..($insertIndex-1)]
        $newLines += '    <link rel="stylesheet" href="assets/css/walkthrough.css">'
        $newLines += $lines[$insertIndex..($lines.Length-1)]
        
        # Escribir el archivo modificado
        $newLines | Set-Content $headerFile -Encoding UTF8
        Write-Host "✓ walkthrough.css agregado exitosamente" -ForegroundColor Green
    }
} else {
    Write-Host "✓ walkthrough.css ya está incluido" -ForegroundColor Green
}

Write-Host "`n========================================" -ForegroundColor Cyan
Write-Host "   CORRECCIÓN COMPLETADA" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan
Write-Host "`n✅ El walkthrough debería funcionar correctamente ahora" -ForegroundColor Green
Write-Host "🔄 Actualiza tu navegador (Ctrl+F5) y prueba dashboard.php" -ForegroundColor Yellow