<?php
session_start();
$pagina = 'notificaciones';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$isAdmin = in_array((int)($_SESSION['id_rol'] ?? 0), [1, 2], true);

require_once '../config/database.php';
require_once '../config/mail.php';

$pdo = getDatabaseConnection();
ensureSystemMailSettingsSchema($pdo);
ensureEmailLogsSchema($pdo);
ensureUserEmailColumnsSchema($pdo);
ensureScheduledEmailsSchema($pdo);
ensureUserNotificationStateSchema($pdo);

// Generar token CSRF si no existe
if (empty($_SESSION['csrf_token'])) {
    try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } catch (Throwable $e) {
        $_SESSION['csrf_token'] = md5(uniqid((string)mt_rand(), true));
    }
}
$csrfToken = $_SESSION['csrf_token'];

$status = null;
$statusType = 'info';

$userId = (int)($_SESSION['user_id'] ?? 0);
$userEmail = trim((string)($_SESSION['user_email'] ?? ''));
if ($userEmail === '' && $userId > 0) {
    try {
        $stmtEmail = $pdo->prepare("SELECT email FROM usuarios WHERE id_usuario = :id LIMIT 1");
        $stmtEmail->execute([':id' => $userId]);
        $userEmail = trim((string)($stmtEmail->fetchColumn() ?: ''));
        if ($userEmail !== '') $_SESSION['user_email'] = $userEmail;
    } catch (Throwable $e) {
        $userEmail = '';
    }
}

$cursoId = (int)($_POST['curso_id'] ?? 0);
$grupo = trim((string)($_POST['grupo'] ?? 'apoderados'));
$subject = trim((string)($_POST['asunto'] ?? ''));
$message = trim((string)($_POST['mensaje'] ?? ''));
$manualList = trim((string)($_POST['lista_correos'] ?? ''));
$scheduledAtInput = trim((string)($_POST['programado_para'] ?? ''));
$scheduledAtInput = $scheduledAtInput !== '' ? $scheduledAtInput : '';

$getCursos = static function (PDO $db): array {
    if (!dbTableExists($db, 'cursos')) return [];
    return $db->query("SELECT id_curso, nombre FROM cursos ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
};

$cursos = $getCursos($pdo);

$fetchRecipients = static function (PDO $db, string $group, int $courseId, string $manual) : array {
    $emails = [];

    $add = static function (&$emails, $value): void {
        $email = trim((string)$value);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return;
        $emails[strtolower($email)] = $email;
    };

    if ($group === 'manual') {
        $parts = preg_split('/[\s,;]+/', $manual) ?: [];
        foreach ($parts as $p) $add($emails, $p);
        return array_values($emails);
    }

    if ($group === 'apoderados') {
        if (!dbTableExists($db, 'apoderados')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM apoderados WHERE email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'docentes') {
        if (!dbTableExists($db, 'usuarios')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE id_rol = 3 AND email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'estudiantes') {
        if (!dbTableExists($db, 'usuarios')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE id_rol = 4 AND email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'admins') {
        if (!dbTableExists($db, 'usuarios')) return [];
        $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE id_rol IN (1,2) AND email IS NOT NULL AND email != ''");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        return array_values($emails);
    }

    if ($group === 'curso') {
        if ($courseId <= 0) return [];

        $anioLectivo = getActiveAcademicYearId($db);
        $hasMatriculas = dbTableExists($db, 'matriculas');
        $hasMatriculaAnio = $hasMatriculas ? dbColumnExists($db, 'matriculas', 'id_anio_lectivo') : false;

        if ($hasMatriculas) {
            $whereAnio = ($hasMatriculaAnio && $anioLectivo) ? " AND m.id_anio_lectivo = :id_anio " : "";
            $sql = "
                SELECT DISTINCT u.email
                FROM matriculas m
                INNER JOIN alumnos a ON a.id_alumno = m.id_alumno
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                WHERE m.id_curso = :id_curso
                  AND u.email IS NOT NULL AND u.email != ''
                  $whereAnio
            ";
            $stmt = $db->prepare($sql);
            $params = [':id_curso' => $courseId];
            if ($hasMatriculaAnio && $anioLectivo) $params[':id_anio'] = $anioLectivo;
            $stmt->execute($params);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);

            if (dbTableExists($db, 'alumno_apoderado') && dbTableExists($db, 'apoderados')) {
                $sqlAp = "
                    SELECT DISTINCT ap.email
                    FROM matriculas m
                    INNER JOIN alumno_apoderado aa ON aa.id_alumno = m.id_alumno
                    INNER JOIN apoderados ap ON ap.id_apoderado = aa.id_apoderado
                    WHERE m.id_curso = :id_curso
                      AND ap.email IS NOT NULL AND ap.email != ''
                      $whereAnio
                ";
                $stmtAp = $db->prepare($sqlAp);
                $stmtAp->execute($params);
                foreach ($stmtAp->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
            }
        } elseif (dbTableExists($db, 'alumnos') && dbColumnExists($db, 'alumnos', 'id_curso')) {
            $stmt = $db->prepare("
                SELECT DISTINCT u.email
                FROM alumnos a
                INNER JOIN usuarios u ON u.id_usuario = a.id_usuario
                WHERE a.id_curso = :id_curso
                  AND u.email IS NOT NULL AND u.email != ''
            ");
            $stmt->execute([':id_curso' => $courseId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);

            if (dbTableExists($db, 'alumno_apoderado') && dbTableExists($db, 'apoderados')) {
                $stmtAp = $db->prepare("
                    SELECT DISTINCT ap.email
                    FROM alumnos a
                    INNER JOIN alumno_apoderado aa ON aa.id_alumno = a.id_alumno
                    INNER JOIN apoderados ap ON ap.id_apoderado = aa.id_apoderado
                    WHERE a.id_curso = :id_curso
                      AND ap.email IS NOT NULL AND ap.email != ''
                ");
                $stmtAp->execute([':id_curso' => $courseId]);
                foreach ($stmtAp->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
            }
        }

        return array_values($emails);
    }

    if ($group === 'todo') {
        if (dbTableExists($db, 'usuarios')) {
            $stmt = $db->query("SELECT DISTINCT email FROM usuarios WHERE email IS NOT NULL AND email != ''");
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        }
        if (dbTableExists($db, 'apoderados')) {
            $stmt = $db->query("SELECT DISTINCT email FROM apoderados WHERE email IS NOT NULL AND email != ''");
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $e) $add($emails, $e);
        }
        return array_values($emails);
    }

    return [];
};

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_masivo'])) {
    if ($subject === '' || $message === '') {
        $statusType = 'warning';
        $status = 'Completa asunto y mensaje.';
    } else {
        $recipients = $fetchRecipients($pdo, $grupo, $cursoId, $manualList);
        if (count($recipients) === 0) {
            $statusType = 'warning';
            $status = 'No se encontraron destinatarios con correo.';
        } else {
            $html = act_email_masivo_html($pdo, $subject, $message);
            $result = sendBulkEmail($recipients, $subject, $html, 'notifications', $pdo, 'masivo');
            $statusType = ($result['errors'] ?? 0) > 0 ? 'warning' : 'success';
            $status = 'Enviados: ' . (int)($result['sent'] ?? 0) . ' / ' . (int)($result['total'] ?? 0) . '. Errores: ' . (int)($result['errors'] ?? 0) . '.';
        }
    }
}

$parseScheduledAt = static function (string $input): ?string {
    $value = trim($input);
    if ($value === '') return null;
    $dt = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
    if ($dt instanceof DateTimeImmutable) {
        return $dt->format('Y-m-d H:i:s');
    }
    $dt = new DateTimeImmutable($value);
    return $dt->format('Y-m-d H:i:s');
};

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['programar_masivo'])) {
    if ($subject === '' || $message === '') {
        $statusType = 'warning';
        $status = 'Completa asunto y mensaje.';
    } else {
        try {
            $scheduledAt = $parseScheduledAt($scheduledAtInput);
        } catch (Throwable $e) {
            $scheduledAt = null;
        }

        if ($scheduledAt === null) {
            $statusType = 'warning';
            $status = 'Selecciona fecha y hora para programar el envío.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO scheduled_emails (creado_por, grupo, curso_id, lista_manual, asunto, mensaje, scheduled_at, estado)
                    VALUES (:creado_por, :grupo, :curso_id, :lista_manual, :asunto, :mensaje, :scheduled_at, 'programado')
                ");
                $stmt->execute([
                    ':creado_por' => (int)($_SESSION['user_id'] ?? 0),
                    ':grupo' => $grupo,
                    ':curso_id' => $cursoId > 0 ? $cursoId : null,
                    ':lista_manual' => $manualList !== '' ? $manualList : null,
                    ':asunto' => $subject,
                    ':mensaje' => $message,
                    ':scheduled_at' => $scheduledAt,
                ]);

                $statusType = 'success';
                $status = 'Envío programado para ' . $scheduledAt . '.';
            } catch (Throwable $e) {
                $statusType = 'danger';
                $status = 'No se pudo programar el envío.';
            }
        }
    }
}

if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancelar_programado'])) {
    $idCancel = (int)($_POST['id_programado'] ?? 0);
    if ($idCancel > 0) {
        try {
            $stmt = $pdo->prepare("UPDATE scheduled_emails SET estado = 'cancelado' WHERE id = :id AND estado = 'programado'");
            $stmt->execute([':id' => $idCancel]);
            $statusType = 'success';
            $status = $stmt->rowCount() > 0 ? 'Envío programado cancelado.' : 'No se pudo cancelar (ya se procesó o no existe).';
        } catch (Throwable $e) {
            $statusType = 'danger';
            $status = 'No se pudo cancelar el envío programado.';
        }
    }
}

$logs = [];
$scheduled = [];
$myLogs = [];

try {
    if ($isAdmin) {
        $stmt = $pdo->query("
            SELECT id, destinatario, asunto, tipo, estado, fecha
            FROM email_logs
            ORDER BY fecha DESC, id DESC
            LIMIT 200
        ");
        $logs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmt2 = $pdo->query("
            SELECT id, grupo, curso_id, asunto, scheduled_at, estado, enviado_en, enviados_total, errores_total
            FROM scheduled_emails
            ORDER BY scheduled_at DESC, id DESC
            LIMIT 100
        ");
        $scheduled = $stmt2->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } else {
        if ($userEmail !== '' && filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
            $stmt = $pdo->prepare("
                SELECT id, asunto, tipo, estado, fecha
                FROM email_logs
                WHERE LOWER(destinatario) = LOWER(:email)
                  AND estado = 'enviado'
                ORDER BY fecha DESC, id DESC
                LIMIT 100
            ");
            $stmt->execute([':email' => $userEmail]);
            $myLogs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
    }
} catch (Throwable $e) {
}

if ($userId > 0) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO user_notification_state (user_id, last_seen_at)
            VALUES (:id, NOW())
            ON DUPLICATE KEY UPDATE last_seen_at = NOW()
        ");
        $stmt->execute([':id' => $userId]);
    } catch (Throwable $e) {
    }
}
?>

<?php include 'includes/header.php'; ?>
<?php include 'includes/navbar.php'; ?>

<main class="admin-main">
    <div class="container-fluid">
        <div class="d-flex align-items-start justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <h1 class="h4 mb-1">Notificaciones</h1>
                <div class="text-muted"><?php echo $isAdmin ? 'Envío masivo e historial de correos.' : 'Resumen de notificaciones recibidas.'; ?></div>
            </div>
        </div>

        <?php if ($status !== null): ?>
            <div class="alert alert-<?php echo htmlspecialchars($statusType, ENT_QUOTES, 'UTF-8'); ?> shadow-sm">
                <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php
        // Cargar o guardar configuración del Recordatorio Mensual a Docentes
        $configRecordatorio = [
            'activo' => 1,
            'destinatario' => 'profesores@liceotecnicopuentenuble.cl',
            'remitente' => 'actitudinal@liceotecnicopuentenuble.cl',
            'asunto' => 'Recordatorio Actitudinales',
            'mensaje' => "Estimados(as):\n\nEsperando que se encuentren bien, les recordamos realizar oportunamente el ingreso de las evaluaciones actitudinales correspondientes al periodo actual.\n\nAgradecemos desde ya su compromiso y colaboración.\n\nSaludos cordiales.",
            'dia_mes' => 25,
            'hora' => '09:00'
        ];

        if ($isAdmin) {
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_config_recordatorio'])) {
                $tokenReq = $_POST['csrf_token'] ?? '';
                if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$tokenReq)) {
                    $statusType = 'danger';
                    $status = 'Error de validación de seguridad CSRF.';
                } else {
                    $recActivo = isset($_POST['rec_activo']) ? 1 : 0;
                    $recAsunto = trim((string)($_POST['rec_asunto'] ?? 'Recordatorio Actitudinales'));
                    $recMensaje = trim((string)($_POST['rec_mensaje'] ?? ''));
                    $recDia = max(1, min(28, (int)($_POST['rec_dia'] ?? 25)));
                    $recHora = trim((string)($_POST['rec_hora'] ?? '09:00'));

                    try {
                        $stmtRecSave = $pdo->prepare("
                            INSERT INTO configuracion_recordatorio_mensual (id, activo, destinatario, remitente, asunto, mensaje, dia_mes, hora, actualizado_por)
                            VALUES (1, :activo, 'profesores@liceotecnicopuentenuble.cl', 'actitudinal@liceotecnicopuentenuble.cl', :asunto, :mensaje, :dia, :hora, :admin_id)
                            ON DUPLICATE KEY UPDATE
                                activo = VALUES(activo),
                                asunto = VALUES(asunto),
                                mensaje = VALUES(mensaje),
                                dia_mes = VALUES(dia_mes),
                                hora = VALUES(hora),
                                actualizado_por = VALUES(actualizado_por)
                        ");
                        $stmtRecSave->execute([
                            ':activo' => $recActivo,
                            ':asunto' => $recAsunto,
                            ':mensaje' => $recMensaje,
                            ':dia' => $recDia,
                            ':hora' => $recHora . ':00',
                            ':admin_id' => $userId
                        ]);
                        $statusType = 'success';
                        $status = 'Configuración del recordatorio mensual guardada correctamente.';
                    } catch (Throwable $e) {
                        $statusType = 'danger';
                        $status = 'Error al guardar la configuración del recordatorio.';
                    }
                }
            }

            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ejecutar_recordatorio_manual'])) {
                $tokenReq = $_POST['csrf_token'] ?? '';
                if (!hash_equals($_SESSION['csrf_token'] ?? '', (string)$tokenReq)) {
                    $statusType = 'danger';
                    $status = 'Error de validación de seguridad CSRF.';
                } else {
                    $periodoActual = date('Y-m');
                    try {
                        $stmtGetRec = $pdo->query("SELECT * FROM configuracion_recordatorio_mensual WHERE id = 1 LIMIT 1");
                        $rowRec = $stmtGetRec->fetch(PDO::FETCH_ASSOC);
                        $asuntoMail = $rowRec['asunto'] ?? 'Recordatorio Actitudinales';
                        $mensajeMail = $rowRec['mensaje'] ?? "Estimados(as):\n\nEsperando que se encuentren bien, les recordamos realizar oportunamente el ingreso de las evaluaciones actitudinales correspondientes al periodo actual.\n\nAgradecemos desde ya su compromiso y colaboración.\n\nSaludos cordiales.";

                        $htmlRecordatorio = act_email_masivo_html($pdo, $asuntoMail, $mensajeMail);
                        $res = sendBulkEmail(['profesores@liceotecnicopuentenuble.cl'], $asuntoMail, $htmlRecordatorio, 'notifications', $pdo, 'recordatorio');

                        $stmtLog = $pdo->prepare("
                            INSERT INTO log_recordatorio_docentes (periodo_mes, destinatario, asunto, resultado, modo, ejecutado_por)
                            VALUES (:periodo, 'profesores@liceotecnicopuentenuble.cl', :asunto, 'exito', 'manual', :admin_id)
                        ");
                        $stmtLog->execute([':periodo' => $periodoActual, ':asunto' => $asuntoMail, ':admin_id' => $userId]);

                        $statusType = 'success';
                        $status = 'Recordatorio mensual ejecutado manualmente con éxito.';
                    } catch (Throwable $e) {
                        $statusType = 'danger';
                        $status = 'Error al ejecutar el recordatorio manual.';
                    }
                }
            }

            try {
                $stmtGetRec = $pdo->query("SELECT * FROM configuracion_recordatorio_mensual WHERE id = 1 LIMIT 1");
                $rowRec = $stmtGetRec->fetch(PDO::FETCH_ASSOC);
                if ($rowRec) {
                    $configRecordatorio['activo'] = (int)$rowRec['activo'];
                    $configRecordatorio['asunto'] = $rowRec['asunto'];
                    $configRecordatorio['mensaje'] = $rowRec['mensaje'];
                    $configRecordatorio['dia_mes'] = (int)$rowRec['dia_mes'];
                    $configRecordatorio['hora'] = substr((string)$rowRec['hora'], 0, 5);
                }
            } catch (Throwable $e) {}
        }
        ?>

        <?php if ($isAdmin): ?>
        <!-- Panel de Recordatorio Mensual a Docentes -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="fw-bold text-primary"><i class="bi bi-clock-history me-2"></i>Recordatorio Mensual Automático a Docentes</div>
                <span class="badge <?php echo $configRecordatorio['activo'] ? 'bg-success' : 'bg-secondary'; ?>">
                    <?php echo $configRecordatorio['activo'] ? 'Programación Activa' : 'Desactivado'; ?>
                </span>
            </div>
            <div class="card-body">
                <form method="post" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Destinatario Fijo</label>
                            <input type="text" class="form-control bg-light" value="profesores@liceotecnicopuentenuble.cl" readonly>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Remitente Fijo</label>
                            <input type="text" class="form-control bg-light" value="actitudinal@liceotecnicopuentenuble.cl" readonly>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Asunto del Correo</label>
                            <input type="text" class="form-control" name="rec_asunto" value="<?php echo htmlspecialchars($configRecordatorio['asunto'], ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Día del Mes (1-28)</label>
                            <input type="number" class="form-control" name="rec_dia" min="1" max="28" value="<?php echo (int)$configRecordatorio['dia_mes']; ?>" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fw-semibold">Hora de Envío</label>
                            <input type="time" class="form-control" name="rec_hora" value="<?php echo htmlspecialchars($configRecordatorio['hora'], ENT_QUOTES, 'UTF-8'); ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Mensaje del Recordatorio</label>
                            <textarea class="form-control" name="rec_mensaje" rows="5" required><?php echo htmlspecialchars($configRecordatorio['mensaje'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <div class="col-12 d-flex align-items-center justify-content-between flex-wrap gap-2 pt-2">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="rec_activo" id="recActivoSwitch" <?php echo $configRecordatorio['activo'] ? 'checked' : ''; ?>>
                                <label class="form-check-label fw-semibold" for="recActivoSwitch">Activar envío automático mensual</label>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" name="ejecutar_recordatorio_manual" value="1" class="btn btn-outline-warning btn-sm">
                                    <i class="bi bi-play-circle me-1"></i>Ejecutar Ahora
                                </button>
                                <button type="submit" name="guardar_config_recordatorio" value="1" class="btn btn-primary btn-sm">
                                    <i class="bi bi-save me-1"></i>Guardar Configuración
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <div class="row g-3">
            <div class="col-12 col-xl-6">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white">
                        <div class="fw-semibold">Enviar notificación</div>
                    </div>
                    <div class="card-body">
                        <form method="post" autocomplete="off">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label">Grupo</label>
                                    <select class="form-select" name="grupo" id="grupoSelect">
                                        <option value="apoderados" <?php echo $grupo === 'apoderados' ? 'selected' : ''; ?>>Apoderados</option>
                                        <option value="estudiantes" <?php echo $grupo === 'estudiantes' ? 'selected' : ''; ?>>Estudiantes</option>
                                        <option value="docentes" <?php echo $grupo === 'docentes' ? 'selected' : ''; ?>>Docentes</option>
                                        <option value="admins" <?php echo $grupo === 'admins' ? 'selected' : ''; ?>>Administración</option>
                                        <option value="curso" <?php echo $grupo === 'curso' ? 'selected' : ''; ?>>Por curso (estudiantes + apoderados)</option>
                                        <option value="todo" <?php echo $grupo === 'todo' ? 'selected' : ''; ?>>Todos</option>
                                        <option value="manual" <?php echo $grupo === 'manual' ? 'selected' : ''; ?>>Lista manual</option>
                                    </select>
                                </div>
                                <div class="col-12" id="cursoBox" style="display:none;">
                                    <label class="form-label">Curso</label>
                                    <select class="form-select" name="curso_id">
                                        <option value="0">Seleccione un curso</option>
                                        <?php foreach ($cursos as $c): ?>
                                            <option value="<?php echo (int)($c['id_curso'] ?? 0); ?>" <?php echo $cursoId === (int)($c['id_curso'] ?? 0) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars((string)($c['nombre'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-12" id="manualBox" style="display:none;">
                                    <label class="form-label">Correos (separados por coma, espacio o salto de línea)</label>
                                    <textarea class="form-control" name="lista_correos" rows="3" placeholder="correo1@dominio.cl, correo2@dominio.cl"><?php echo htmlspecialchars($manualList, ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Asunto</label>
                                    <input class="form-control" type="text" name="asunto" value="<?php echo htmlspecialchars($subject, ENT_QUOTES, 'UTF-8'); ?>" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Mensaje</label>
                                    <textarea class="form-control" name="mensaje" rows="7" required><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></textarea>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Programar para</label>
                                    <input class="form-control" type="datetime-local" name="programado_para" value="<?php echo htmlspecialchars($scheduledAtInput, ENT_QUOTES, 'UTF-8'); ?>">
                                </div>
                                <div class="col-12">
                                    <button class="btn btn-primary" type="submit" name="enviar_masivo" value="1">
                                        <i class="bi bi-send"></i>
                                        Enviar ahora
                                    </button>
                                    <button class="btn btn-outline-primary ms-1" type="submit" name="programar_masivo" value="1">
                                        <i class="bi bi-calendar2-event"></i>
                                        Programar
                                    </button>
                                </div>
                            </div>
                        </form>
                        <script>
                            (function () {
                                const sel = document.getElementById('grupoSelect');
                                const cursoBox = document.getElementById('cursoBox');
                                const manualBox = document.getElementById('manualBox');
                                if (!sel || !cursoBox || !manualBox) return;
                                const sync = () => {
                                    const v = sel.value;
                                    cursoBox.style.display = v === 'curso' ? '' : 'none';
                                    manualBox.style.display = v === 'manual' ? '' : 'none';
                                };
                                sel.addEventListener('change', sync);
                                sync();
                            })();
                        </script>
                    </div>
                </div>
            </div>

            <div class="col-12 col-xl-6">
                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div class="fw-semibold">Historial (últimos 200)</div>
                        <a class="btn btn-sm btn-outline-secondary" href="notificaciones.php">
                            <i class="bi bi-arrow-clockwise"></i>
                            Actualizar
                        </a>
                    </div>
                    <div class="card-body">
                        <?php if (count($logs) === 0): ?>
                            <div class="text-muted">No hay registros de envío.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Tipo</th>
                                            <th>Estado</th>
                                            <th>Destinatario</th>
                                            <th>Asunto</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($logs as $r): ?>
                                            <?php
                                                $tipo = (string)($r['tipo'] ?? '');
                                                $estado = (string)($r['estado'] ?? '');
                                                $badge = $estado === 'enviado' ? 'bg-success' : 'bg-danger';
                                            ?>
                                            <tr>
                                                <td class="text-nowrap"><?php echo htmlspecialchars((string)($r['fecha'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td class="text-nowrap"><?php echo htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td class="text-nowrap"><span class="badge <?php echo $badge; ?>"><?php echo htmlspecialchars($estado, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                                <td style="max-width:220px;word-break:break-all;"><?php echo htmlspecialchars((string)($r['destinatario'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                                <td style="max-width:260px;"><?php echo htmlspecialchars((string)($r['asunto'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm border-0 mt-3">
            <div class="card-header bg-white d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="fw-semibold">Programados (últimos 100)</div>
                <a class="btn btn-sm btn-outline-secondary" href="notificaciones.php">
                    <i class="bi bi-arrow-clockwise"></i>
                    Actualizar
                </a>
            </div>
            <div class="card-body">
                <?php if (count($scheduled) === 0): ?>
                    <div class="text-muted">No hay envíos programados.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Grupo</th>
                                    <th>Estado</th>
                                    <th>Asunto</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($scheduled as $r): ?>
                                    <?php
                                        $estado = (string)($r['estado'] ?? '');
                                        $badge = $estado === 'enviado' ? 'bg-success' : ($estado === 'programado' ? 'bg-primary' : ($estado === 'procesando' ? 'bg-warning text-dark' : 'bg-secondary'));
                                        $grupoTxt = (string)($r['grupo'] ?? '');
                                        $idProg = (int)($r['id'] ?? 0);
                                    ?>
                                    <tr>
                                        <td class="text-nowrap"><?php echo htmlspecialchars((string)($r['scheduled_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="text-nowrap"><?php echo htmlspecialchars($grupoTxt, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="text-nowrap"><span class="badge <?php echo $badge; ?>"><?php echo htmlspecialchars($estado, ENT_QUOTES, 'UTF-8'); ?></span></td>
                                        <td style="max-width:520px;"><?php echo htmlspecialchars((string)($r['asunto'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="text-end">
                                            <?php if ($estado === 'programado'): ?>
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="id_programado" value="<?php echo $idProg; ?>">
                                                    <button class="btn btn-sm btn-outline-danger" type="submit" name="cancelar_programado" value="1">
                                                        <i class="bi bi-x-circle"></i>
                                                        Cancelar
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="fw-semibold">Mis notificaciones (últimas 100)</div>
                    <a class="btn btn-sm btn-outline-secondary" href="notificaciones.php">
                        <i class="bi bi-arrow-clockwise"></i>
                        Actualizar
                    </a>
                </div>
                <div class="card-body">
                    <?php if ($userEmail === '' || !filter_var($userEmail, FILTER_VALIDATE_EMAIL)): ?>
                        <div class="alert alert-warning shadow-sm mb-0">
                            Tu usuario no tiene un correo configurado. Solicita a administración que lo agregue para recibir notificaciones.
                        </div>
                    <?php elseif (count($myLogs) === 0): ?>
                        <div class="text-muted">No hay notificaciones registradas para <?php echo htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8'); ?>.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Tipo</th>
                                        <th>Asunto</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($myLogs as $r): ?>
                                        <tr>
                                            <td class="text-nowrap"><?php echo htmlspecialchars((string)($r['fecha'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="text-nowrap"><?php echo htmlspecialchars((string)($r['tipo'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td><?php echo htmlspecialchars((string)($r['asunto'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php include 'includes/footer.php'; ?>
