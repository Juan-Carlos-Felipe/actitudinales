<?php
function generarImagenIniciales($nombre, $size = 128) {
    $iniciales = strtoupper(substr($nombre, 0, 1));
    
    // Crear imagen
    $imagen = imagecreatetruecolor($size, $size);
    
    // Colores
    $colorFondo = imagecolorallocate($imagen, 70, 128, 255); // Azul similar al tema
    $colorTexto = imagecolorallocate($imagen, 255, 255, 255); // Blanco
    
    // Rellenar fondo
    imagefilledrectangle($imagen, 0, 0, $size, $size, $colorFondo);
    
    // Configurar fuente
    $fontSize = $size * 0.5;
    $font = realpath(__DIR__ . '/assets/fonts/opensans/OpenSans-Bold.ttf');
    
    // Obtener dimensiones del texto
    $bbox = imagettfbbox($fontSize, 0, $font, $iniciales);
    $x = ceil(($size - $bbox[2]) / 2);
    $y = ceil(($size + $bbox[1]) / 2);
    
    // Agregar texto
    imagettftext($imagen, $fontSize, 0, $x, $y, $colorTexto, $font, $iniciales);
    
    // Iniciar buffer de salida
    ob_start();
    imagepng($imagen);
    $imageData = ob_get_clean();
    
    imagedestroy($imagen);
    
    return 'data:image/png;base64,' . base64_encode($imageData);
}
?>