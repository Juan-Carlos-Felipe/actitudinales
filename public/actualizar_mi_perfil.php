<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

try {
    if (!isset($_SESSION['user_id'])) {
        throw new Exception('Usuario no autenticado');
    }

    $pdo = getDatabaseConnection();
    $idUsuario = (int)$_SESSION['user_id'];

    $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
    $nombres = isset($_POST['nombres']) ? trim((string)$_POST['nombres']) : '';
    $apellidos = isset($_POST['apellidos']) ? trim((string)$_POST['apellidos']) : '';

    $pdo->beginTransaction();

    if ($email !== '') {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception('Correo inválido');
        }

        $stmtEmail = $pdo->prepare("
            SELECT COUNT(*) 
            FROM usuarios 
            WHERE email = :email AND id_usuario <> :id
        ");
        $stmtEmail->execute([':email' => $email, ':id' => $idUsuario]);
        if ((int)$stmtEmail->fetchColumn() > 0) {
            throw new Exception('Ese correo ya está registrado');
        }

        $stmtUpdateUsuario = $pdo->prepare("UPDATE usuarios SET email = :email WHERE id_usuario = :id");
        $stmtUpdateUsuario->execute([':email' => $email, ':id' => $idUsuario]);
    }

    $stmtHasProfesor = $pdo->prepare("SELECT id_profesor FROM profesores WHERE id_usuario = :id LIMIT 1");
    $stmtHasProfesor->execute([':id' => $idUsuario]);
    $idProfesor = $stmtHasProfesor->fetchColumn();

    $stmtHasAlumno = $pdo->prepare("SELECT id_alumno FROM alumnos WHERE id_usuario = :id LIMIT 1");
    $stmtHasAlumno->execute([':id' => $idUsuario]);
    $idAlumno = $stmtHasAlumno->fetchColumn();

    if (($nombres !== '' || $apellidos !== '') && $idProfesor) {
        $stmtUpdateProfesor = $pdo->prepare("
            UPDATE profesores
            SET nombres = COALESCE(NULLIF(:nombres,''), nombres),
                apellidos = COALESCE(NULLIF(:apellidos,''), apellidos)
            WHERE id_usuario = :id
        ");
        $stmtUpdateProfesor->execute([
            ':nombres' => $nombres,
            ':apellidos' => $apellidos,
            ':id' => $idUsuario
        ]);
    } elseif (($nombres !== '' || $apellidos !== '') && $idAlumno) {
        $stmtUpdateAlumno = $pdo->prepare("
            UPDATE alumnos
            SET nombres = COALESCE(NULLIF(:nombres,''), nombres),
                apellidos = COALESCE(NULLIF(:apellidos,''), apellidos)
            WHERE id_usuario = :id
        ");
        $stmtUpdateAlumno->execute([
            ':nombres' => $nombres,
            ':apellidos' => $apellidos,
            ':id' => $idUsuario
        ]);
    }

    $imagenUrl = null;
    if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['profile_image']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Error al recibir la imagen');
        }

        $tmp = $_FILES['profile_image']['tmp_name'];
        $mime = mime_content_type($tmp);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowed[$mime])) {
            throw new Exception('Formato de imagen no permitido');
        }

        $ext = $allowed[$mime];
        $fileName = time() . '_' . $idUsuario . '_profile.' . $ext;
        $uploadDir = __DIR__ . '/assets/images/user/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        $dest = $uploadDir . $fileName;
        if (!move_uploaded_file($tmp, $dest)) {
            throw new Exception('Error al guardar la imagen');
        }

        $stmtUpdateImg = $pdo->prepare("UPDATE usuarios SET imagen_perfil = :img WHERE id_usuario = :id");
        $stmtUpdateImg->execute([':img' => $fileName, ':id' => $idUsuario]);
        $_SESSION['imagen_perfil'] = $fileName;
        $imagenUrl = 'assets/images/user/' . $fileName;
    }

    $stmtPerfil = $pdo->prepare("
        SELECT u.username, u.email,
               p.nombres AS profesor_nombres, p.apellidos AS profesor_apellidos,
               a.nombres AS alumno_nombres, a.apellidos AS alumno_apellidos,
               u.imagen_perfil
        FROM usuarios u
        LEFT JOIN profesores p ON p.id_usuario = u.id_usuario
        LEFT JOIN alumnos a ON a.id_usuario = u.id_usuario
        WHERE u.id_usuario = :id
        LIMIT 1
    ");
    $stmtPerfil->execute([':id' => $idUsuario]);
    $row = $stmtPerfil->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new Exception('Usuario no encontrado');
    }

    $nombresFinal = $row['profesor_nombres'] ?? $row['alumno_nombres'] ?? '';
    $apellidosFinal = $row['profesor_apellidos'] ?? $row['alumno_apellidos'] ?? '';
    $nombreCompleto = trim(($nombresFinal ? $nombresFinal : '') . ' ' . ($apellidosFinal ? $apellidosFinal : ''));
    if ($nombreCompleto === '') $nombreCompleto = $row['username'];

    if ($imagenUrl === null) {
        $img = $row['imagen_perfil'] ?: ($_SESSION['imagen_perfil'] ?? 'user_1.png');
        $imagenUrl = 'assets/images/user/' . $img;
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'nombre_completo' => $nombreCompleto,
        'email' => $row['email'],
        'imagen_url' => $imagenUrl
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

