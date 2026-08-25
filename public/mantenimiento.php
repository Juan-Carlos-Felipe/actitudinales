<?php
session_start();
require_once '../config/database.php';

$preview = isset($_GET['preview']) && (string)$_GET['preview'] === '1';
$rol = (int)($_SESSION['id_rol'] ?? 0);
$isAdmin = in_array($rol, [1, 2], true);

$settings = null;
try {
    $db = getDatabaseConnection();
    $settings = getSystemMaintenanceSettings($db);
} catch (Throwable $e) {
    $settings = [
        'mantenimiento_activo' => 1,
        'mantenimiento_titulo' => 'Sistema en mantenimiento',
        'mantenimiento_mensaje' => "Estamos realizando mejoras para brindarte una mejor experiencia.\nEl sistema estará disponible nuevamente en breve.",
        'mantenimiento_contador' => 0,
        'mantenimiento_reapertura' => null,
    ];
}

$activo = (int)($settings['mantenimiento_activo'] ?? 0) === 1;
if (!$activo && !$preview) {
    if (isset($_SESSION['user_id'])) {
        header('Location: dashboard.php');
        exit;
    }
    header('Location: index.php');
    exit;
}

if ($preview && !$isAdmin) {
    header('Location: index.php');
    exit;
}

$title = trim((string)($settings['mantenimiento_titulo'] ?? 'Sistema en mantenimiento'));
if ($title === '') $title = 'Sistema en mantenimiento';

$message = (string)($settings['mantenimiento_mensaje'] ?? '');
if (trim($message) === '') {
    $message = "Estamos realizando mejoras para brindarte una mejor experiencia.\nEl sistema estará disponible nuevamente en breve.";
}

$countdownEnabled = (int)($settings['mantenimiento_contador'] ?? 0) === 1;
$reopenAtIso = '';
if (!empty($settings['mantenimiento_reapertura'])) {
    try {
        $dt = new DateTime((string)$settings['mantenimiento_reapertura']);
        $reopenAtIso = $dt->format('Y-m-d\TH:i:s');
    } catch (Throwable $e) {
        $reopenAtIso = '';
    }
}

$logoPath = 'assets/images/insignia.png';
$hasLogo = is_file(__DIR__ . '/' . $logoPath);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b1220">
    <title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> - Sistema Actitudinal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{
            --bg0:#070a12;
            --bg1:#0b1220;
            --card:rgba(255,255,255,.08);
            --card2:rgba(255,255,255,.12);
            --border:rgba(255,255,255,.12);
            --text:rgba(255,255,255,.92);
            --muted:rgba(255,255,255,.68);
            --muted2:rgba(255,255,255,.55);
            --accent:#4f7cff;
            --accent2:#7c3aed;
            --warn:#ffb020;
            --ok:#22c55e;
            --botWhite:#f7faff;
            --botWhite2:#e9efff;
            --botStroke:rgba(255,255,255,.42);
            --botBlue:#60a5fa;
            --botBlue2:#2563eb;
            --radius:18px;
            --shadow:0 26px 80px rgba(0,0,0,.45);
        }
        @media (prefers-color-scheme: light) {
            :root{
                --bg0:#f7f8fc;
                --bg1:#eef2ff;
                --card:rgba(255,255,255,.72);
                --card2:rgba(255,255,255,.92);
                --border:rgba(15,23,42,.12);
                --text:rgba(15,23,42,.92);
                --muted:rgba(15,23,42,.65);
                --muted2:rgba(15,23,42,.55);
                --shadow:0 22px 70px rgba(15,23,42,.12);
                --botStroke:rgba(15,23,42,.22);
            }
        }
        html,body{height:100%}
        body{
            margin:0;
            font-family:Inter,system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
            color:var(--text);
            background:
                radial-gradient(900px 600px at 18% 18%, rgba(79,124,255,.28), transparent 55%),
                radial-gradient(860px 620px at 86% 26%, rgba(124,58,237,.22), transparent 56%),
                radial-gradient(920px 720px at 60% 86%, rgba(34,197,94,.10), transparent 60%),
                linear-gradient(180deg, var(--bg0), var(--bg1));
            display:flex;
            align-items:center;
            justify-content:center;
            padding:28px 16px;
        }
        .shell{width:min(980px, 100%)}
        .card{
            border:1px solid var(--border);
            background:linear-gradient(180deg, var(--card2), var(--card));
            border-radius:var(--radius);
            box-shadow:var(--shadow);
            overflow:hidden;
            position:relative;
            backdrop-filter: blur(10px);
        }
        .card::before{
            content:"";
            position:absolute;
            inset:-2px;
            background:radial-gradient(260px 200px at 16% 18%, rgba(255,255,255,.14), transparent 60%),
                       radial-gradient(240px 240px at 86% 22%, rgba(255,255,255,.10), transparent 62%);
            pointer-events:none;
        }
        .card::after{
            content:"";
            position:absolute;
            inset:0;
            background:
                radial-gradient(580px 300px at 50% 32%, rgba(79,124,255,.22), transparent 60%),
                radial-gradient(520px 260px at 60% 44%, rgba(124,58,237,.16), transparent 66%);
            opacity:.9;
            pointer-events:none;
        }
        .content{
            position:relative;
            z-index:1;
            padding:22px 22px 18px;
            display:flex;
            flex-direction:column;
            gap:16px;
            min-height: 560px;
        }
        @media (max-width: 520px){
            .content{padding:18px 16px 16px; min-height: 560px;}
        }
        .brand{
            display:flex;
            align-items:center;
            gap:12px;
            justify-content:center;
            text-align:left;
        }
        .logo{
            width:46px;
            height:46px;
            border-radius:14px;
            background:rgba(255,255,255,.12);
            border:1px solid var(--border);
            display:grid;
            place-items:center;
            overflow:hidden;
        }
        .logo img{
            width:100%;
            height:100%;
            object-fit:contain;
            padding:7px;
        }
        .brand-title{
            display:flex;
            flex-direction:column;
            line-height:1.1;
        }
        .brand-title strong{font-size:14px; letter-spacing:.2px;}
        .brand-title span{font-size:12px; color:var(--muted);}
        .pill{
            width:fit-content;
            display:inline-flex;
            align-items:center;
            gap:8px;
            padding:8px 12px;
            border-radius:999px;
            border:1px solid var(--border);
            background:rgba(255,255,255,.08);
            color:var(--muted);
            font-size:12px;
            margin: 0 auto;
        }
        .dot{
            width:9px;height:9px;border-radius:99px;
            background:linear-gradient(180deg, var(--warn), rgba(255,176,32,.55));
            box-shadow:0 0 0 6px rgba(255,176,32,.14);
            animation:pulse 1.35s ease-in-out infinite;
        }
        @keyframes pulse{
            0%,100%{transform:scale(.94); opacity:.85}
            50%{transform:scale(1.06); opacity:1}
        }
        h1{
            margin:0;
            font-size:34px;
            letter-spacing:-.02em;
            text-align:center;
        }
        .msg{
            margin:0;
            color:var(--muted);
            font-size:14px;
            line-height:1.55;
            white-space:pre-line;
            text-align:center;
            max-width: 64ch;
            margin-left:auto;
            margin-right:auto;
        }
        .count{
            margin-top:8px;
            border-top:1px solid var(--border);
            padding-top:14px;
            display:none;
            gap:10px;
            text-align:center;
        }
        .count.is-on{display:grid}
        .count small{color:var(--muted2)}
        .time{
            font-variant-numeric: tabular-nums;
            font-size:22px;
            font-weight:700;
            letter-spacing:-.02em;
        }
        .botWrap{
            width:min(520px, 100%);
            margin: 4px auto 0;
            display:grid;
            place-items:center;
            position:relative;
        }
        .botBg{
            position:absolute;
            inset:-18px -22px -20px -22px;
            pointer-events:none;
            opacity:.9;
            filter: blur(.0px);
        }
        .botSvg{
            width: min(520px, 100%);
            height:auto;
            display:block;
            filter: drop-shadow(0 24px 40px rgba(0,0,0,.26));
        }
        @media (prefers-color-scheme: light){
            .botSvg{filter: drop-shadow(0 18px 36px rgba(15,23,42,.14));}
        }
        .botFloat{transform-origin:center; animation: botFloat 3.9s ease-in-out infinite}
        @keyframes botFloat{
            0%,100%{transform: translateY(0)}
            50%{transform: translateY(7px)}
        }
        .botArmL{transform-box: fill-box; transform-origin: 60% 20%; animation: armL 1.8s ease-in-out infinite}
        .botArmR{transform-box: fill-box; transform-origin: 40% 20%; animation: armR 1.8s ease-in-out infinite}
        @keyframes armL{
            0%,100%{transform: rotate(-10deg) translateY(0)}
            50%{transform: rotate(12deg) translateY(1px)}
        }
        @keyframes armR{
            0%,100%{transform: rotate(8deg) translateY(0)}
            50%{transform: rotate(-12deg) translateY(1px)}
        }
        .botBlink{transform-box: fill-box; transform-origin: center; animation: blink 5.2s linear infinite}
        @keyframes blink{
            0%, 2.2%, 100%{transform: scaleY(1)}
            1.1%{transform: scaleY(.12)}
            52%, 54.2%{transform: scaleY(1)}
            53.1%{transform: scaleY(.12)}
        }
        .botGlow{animation: glow 2.2s ease-in-out infinite}
        @keyframes glow{
            0%,100%{opacity:.8}
            50%{opacity:1}
        }
        .codeLine{animation: code 1.9s ease-in-out infinite}
        .codeLine.d2{animation-duration:2.35s}
        .codeLine.d3{animation-duration:1.55s}
        @keyframes code{
            0%{transform: translateX(-6px); opacity:.55}
            50%{transform: translateX(6px); opacity:1}
            100%{transform: translateX(-6px); opacity:.65}
        }
        .spark{transform-origin:center; animation:spark 1.45s ease-in-out infinite}
        @keyframes spark{
            0%{opacity:0; transform: scale(.85) rotate(-8deg)}
            34%{opacity:1; transform: scale(1) rotate(12deg)}
            70%{opacity:0; transform: scale(.9) rotate(22deg)}
            100%{opacity:0; transform: scale(.85) rotate(28deg)}
        }
        .gearSpin{transform-origin: center; transform-box: fill-box; animation: gear 5.8s linear infinite}
        @keyframes gear{to{transform: rotate(360deg)}}

        #botStage[data-state]{--eyeX:0px;--eyeY:0px;--eyeDX:0px;--eyeDY:0px;--squint:0;--blink:0;}
        #botStage{--swing:1}
        #botStage .botRig{transform-origin:center; animation: rigFloat 3.8s ease-in-out infinite}
        @keyframes rigFloat{0%,100%{transform:translateY(0)}50%{transform:translateY(7px)}}

        .eyeDot{
            transform-box: fill-box;
            transform-origin:center;
            transform: translate(calc(var(--eyeX) + var(--eyeDX)), calc(var(--eyeY) + var(--eyeDY))) scaleY(calc(1 - (var(--squint) * .55)));
            opacity: calc(1 - var(--blink));
            transition: transform .22s ease, opacity .12s ease;
        }
        .head{transform-box: fill-box; transform-origin: 50% 64%}
        .armL{transform-box: fill-box; transform-origin: 62% 18%}
        .armR{transform-box: fill-box; transform-origin: 38% 18%}

        #botStage .scene{opacity:0; transform:translateY(6px) scale(.985); transition: opacity .35s ease, transform .35s ease}
        #botStage[data-state="typing"] .sceneTyping,
        #botStage[data-state="fix"] .sceneFix,
        #botStage[data-state="analyze"] .sceneAnalyze,
        #botStage[data-state="think"] .sceneThink,
        #botStage[data-state="celebrate"] .sceneCelebrate,
        #botStage[data-state="wave"] .sceneTyping,
        #botStage[data-state="oops"] .sceneOops{
            opacity:1;
            transform:translateY(0) scale(1);
        }

        #botStage[data-state="wave"]{--eyeX:0px;--eyeY:-1px;--squint:0}
        #botStage[data-state="wave"] .head{animation: headWave 1.05s ease-in-out infinite}
        #botStage[data-state="wave"] .armL{animation: armWave 1.05s ease-in-out infinite}
        #botStage[data-state="wave"] .armR{animation: armWaveRest 1.05s ease-in-out infinite}
        @keyframes headWave{0%,100%{transform:rotate(-4deg)}50%{transform:rotate(6deg)}}
        @keyframes armWave{
            0%,100%{transform:rotate(-84deg) translate(0,-2px)}
            25%{transform:rotate(-72deg) translate(-1px,-3px)}
            50%{transform:rotate(-84deg) translate(0,-2px)}
            75%{transform:rotate(-96deg) translate(1px,-3px)}
        }
        @keyframes armWaveRest{
            0%,100%{transform:rotate(10deg) translateY(0)}
            50%{transform:rotate(6deg) translateY(1px)}
        }

        #botStage[data-state="typing"]{--eyeX:1.5px;--eyeY:1.5px;--squint:.08}
        #botStage[data-state="typing"] .armL{animation: armTypeL .62s ease-in-out infinite}
        #botStage[data-state="typing"] .armR{animation: armTypeR .62s ease-in-out infinite}
        @keyframes armTypeL{0%,100%{transform:rotate(-9deg) translateY(0)}50%{transform:rotate(-3deg) translateY(2px)}}
        @keyframes armTypeR{0%,100%{transform:rotate(9deg) translateY(0)}50%{transform:rotate(3deg) translateY(2px)}}
        #botStage[data-state="typing"] .codeLine{animation-duration:1.05s}

        #botStage[data-state="think"]{--eyeX:-1px;--eyeY:0px;--squint:.55}
        #botStage[data-state="think"] .head{animation: headTilt 1.55s ease-in-out infinite}
        @keyframes headTilt{0%,100%{transform:rotate(-6deg)}50%{transform:rotate(8deg)}}
        #botStage[data-state="think"] .armR{animation: armScratch 1.2s ease-in-out infinite}
        @keyframes armScratch{0%,100%{transform:rotate(-48deg) translate(-4px,-10px)}50%{transform:rotate(-26deg) translate(-2px,-14px)}}

        #botStage[data-state="fix"]{--eyeX:0px;--eyeY:1px;--squint:.42}
        #botStage[data-state="fix"] .armR{animation: armHammer .74s ease-in-out infinite}
        @keyframes armHammer{0%,100%{transform:rotate(-22deg) translateY(0)}55%{transform:rotate(14deg) translateY(2px)}}
        #botStage[data-state="fix"] .sparkFx{animation:sparkBurst .74s ease-in-out infinite}
        @keyframes sparkBurst{0%{opacity:0; transform:scale(.75) rotate(-12deg)}48%{opacity:0; transform:scale(.75)}60%{opacity:1; transform:scale(1) rotate(14deg)}100%{opacity:0; transform:scale(.85) rotate(22deg)}}
        #botStage[data-state="fix"] .gearWork{animation: gear 2.8s linear infinite}

        #botStage[data-state="analyze"]{--eyeX:0px;--eyeY:0px;--squint:.28}
        #botStage[data-state="analyze"] .head{animation: headNod 1.35s ease-in-out infinite}
        @keyframes headNod{0%,100%{transform:rotate(4deg)}50%{transform:rotate(-6deg)}}

        #botStage[data-state="celebrate"]{--eyeX:0px;--eyeY:-1px;--squint:0}
        #botStage[data-state="celebrate"] .armL{animation: armUpL .55s ease-in-out infinite}
        #botStage[data-state="celebrate"] .armR{animation: armUpR .55s ease-in-out infinite}
        @keyframes armUpL{0%,100%{transform:rotate(-80deg) translateY(0)}50%{transform:rotate(-68deg) translateY(-2px)}}
        @keyframes armUpR{0%,100%{transform:rotate(80deg) translateY(0)}50%{transform:rotate(68deg) translateY(-2px)}}
        #botStage[data-state="celebrate"] .confetti{animation: confetti 1.2s ease-in-out infinite}
        @keyframes confetti{0%{opacity:0; transform:translateY(8px) scale(.9)}30%{opacity:1}100%{opacity:0; transform:translateY(-18px) scale(1)}}

        #botStage[data-state="oops"]{--eyeX:0px;--eyeY:-1.5px;--squint:.12}
        #botStage[data-state="oops"] .gearDrop{animation: drop 1.35s ease-in-out infinite}
        @keyframes drop{0%{transform:translateY(0) rotate(0)}35%{transform:translateY(44px) rotate(120deg)}60%{transform:translateY(22px) rotate(190deg)}100%{transform:translateY(0) rotate(360deg)}}
        #botStage[data-state="oops"] .armL{animation: armReach 1.35s ease-in-out infinite}
        @keyframes armReach{0%,100%{transform:rotate(-8deg) translate(0,0)}50%{transform:rotate(22deg) translate(0,3px)}}

        .antennaOrb{transform-box: fill-box; transform-origin:center; animation: orbPulse 1.6s ease-in-out infinite}
        @keyframes orbPulse{0%,100%{transform:scale(.92); opacity:.75}50%{transform:scale(1.08); opacity:1}}
        .scarfTail{transform-box: fill-box; transform-origin: 20% 40%; animation: scarf 1.35s ease-in-out infinite}
        @keyframes scarf{0%,100%{transform:rotate(-6deg) translateY(0)}50%{transform:rotate(8deg) translateY(2px)}}
        #botStage[data-state="fix"] .scarfTail{animation-duration:1.05s}
        #botStage[data-state="celebrate"] .scarfTail{animation-duration:.95s}
        .footer{
            margin-top:10px;
            color:var(--muted2);
            font-size:12px;
            text-align:center;
        }
        .footer a{
            color:inherit;
            text-decoration:none;
            border-bottom:1px dashed rgba(255,255,255,.22);
        }
        @media (prefers-color-scheme: light){
            .footer a{border-bottom-color: rgba(15,23,42,.22);}
        }
    </style>
</head>
<body>
    <div class="shell" role="main">
        <section class="card" aria-label="Mantenimiento">
            <div class="content">
                <div class="brand">
                    <div class="logo">
                        <?php if ($hasLogo): ?>
                            <img src="<?php echo htmlspecialchars($logoPath, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo institucional">
                        <?php else: ?>
                            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M12 2.5c-2.7 0-5 2.3-5 5v2.2c0 .4-.2.8-.6 1l-1.2.7c-.8.5-1.2 1.5-.8 2.4l1.1 2.6c.3.8 1.2 1.3 2.1 1.1l1.4-.3c.5-.1 1 .1 1.2.6l.6 1.2c.4.9 1.3 1.4 2.2 1.4s1.8-.5 2.2-1.4l.6-1.2c.2-.5.7-.7 1.2-.6l1.4.3c.9.2 1.8-.3 2.1-1.1l1.1-2.6c.4-.9 0-1.9-.8-2.4l-1.2-.7c-.4-.2-.6-.6-.6-1V7.5c0-2.7-2.3-5-5-5Z" stroke="currentColor" stroke-width="1.2" opacity=".85"/>
                                <path d="M9.1 9.2h5.8M9.4 12h5.2M10.2 14.8h3.6" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" opacity=".85"/>
                            </svg>
                        <?php endif; ?>
                    </div>
                    <div class="brand-title">
                        <strong>Sistema Actitudinal</strong>
                        <span><?php echo $preview ? 'Vista previa' : 'Estado del servicio'; ?></span>
                    </div>
                </div>

                <div class="pill"><span class="dot" aria-hidden="true"></span><span id="botStatus">Nuestro robot está trabajando para mejorar el sistema</span></div>

                <div class="botWrap" aria-hidden="true" id="botStage" data-state="wave">
                    <svg class="botBg" viewBox="0 0 900 520" fill="none" preserveAspectRatio="none">
                        <defs>
                            <linearGradient id="c0" x1="60" y1="40" x2="820" y2="480" gradientUnits="userSpaceOnUse">
                                <stop stop-color="rgba(79,124,255,.35)"/>
                                <stop offset="1" stop-color="rgba(124,58,237,.26)"/>
                            </linearGradient>
                        </defs>
                        <path d="M72 420c84-132 236-210 410-210 158 0 300 58 346 156" stroke="url(#c0)" stroke-width="2" opacity=".45"/>
                        <path d="M120 452c96-146 260-232 448-232 166 0 310 64 360 170" stroke="url(#c0)" stroke-width="1.5" opacity=".35"/>
                        <g opacity=".22" stroke="url(#c0)" stroke-width="1.4">
                            <path d="M180 120h140m38 0h112m46 0h116"/>
                            <path d="M180 160h86m40 0h162m46 0h154"/>
                            <path d="M180 200h172m44 0h146m44 0h122"/>
                            <path d="M240 246h126m52 0h110m52 0h138"/>
                        </g>
                        <g opacity=".22" fill="url(#c0)">
                            <circle cx="242" cy="122" r="4"/>
                            <circle cx="452" cy="160" r="4"/>
                            <circle cx="632" cy="200" r="4"/>
                            <circle cx="356" cy="246" r="4"/>
                            <circle cx="708" cy="246" r="4"/>
                        </g>
                    </svg>

                    <svg class="botSvg" viewBox="0 0 520 520" fill="none" role="img" aria-label="Robot trabajando en mantenimiento">
                        <defs>
                            <linearGradient id="b0" x1="148" y1="102" x2="360" y2="420" gradientUnits="userSpaceOnUse">
                                <stop stop-color="var(--botWhite)"/>
                                <stop offset="1" stop-color="var(--botWhite2)"/>
                            </linearGradient>
                            <linearGradient id="v0" x1="180" y1="146" x2="340" y2="222" gradientUnits="userSpaceOnUse">
                                <stop stop-color="rgba(96,165,250,.95)"/>
                                <stop offset="1" stop-color="rgba(37,99,235,.9)"/>
                            </linearGradient>
                            <linearGradient id="v1" x1="120" y1="260" x2="420" y2="460" gradientUnits="userSpaceOnUse">
                                <stop stop-color="rgba(96,165,250,.42)"/>
                                <stop offset="1" stop-color="rgba(124,58,237,.34)"/>
                            </linearGradient>
                            <linearGradient id="lp0" x1="120" y1="322" x2="392" y2="456" gradientUnits="userSpaceOnUse">
                                <stop stop-color="rgba(255,255,255,.16)"/>
                                <stop offset="1" stop-color="rgba(255,255,255,.08)"/>
                            </linearGradient>
                            <filter id="glow" x="-30%" y="-30%" width="160%" height="160%">
                                <feGaussianBlur stdDeviation="7" result="b"/>
                                <feColorMatrix in="b" type="matrix"
                                    values="0 0 0 0 0.24
                                            0 0 0 0 0.55
                                            0 0 0 0 1
                                            0 0 0 .85 0" result="c"/>
                                <feMerge>
                                    <feMergeNode in="c"/>
                                    <feMergeNode in="SourceGraphic"/>
                                </feMerge>
                            </filter>
                            <pattern id="px" width="6" height="6" patternUnits="userSpaceOnUse">
                                <circle cx="1" cy="1" r="0.9" fill="rgba(255,255,255,.20)"/>
                                <circle cx="4" cy="3" r="0.9" fill="rgba(255,255,255,.14)"/>
                            </pattern>
                        </defs>

                        <g class="botRig">
                            <g opacity=".26">
                                <path d="M114 432c0-34 28-62 62-62h168c34 0 62 28 62 62v10H114v-10Z" fill="rgba(0,0,0,.35)"/>
                            </g>

                            <g class="scene sceneTyping" opacity="1">
                                <path d="M92 312c40-76 108-122 188-122 66 0 124 30 162 78" stroke="url(#v1)" stroke-width="2" opacity=".74"/>
                                <path d="M112 330c44-78 114-124 198-124 70 0 132 34 172 88" stroke="url(#v1)" stroke-width="1.6" opacity=".6"/>
                            </g>

                            <g class="scene sceneAnalyze">
                                <path d="M98 316c46-90 122-144 212-144 76 0 142 38 182 98" stroke="url(#v1)" stroke-width="2" opacity=".66"/>
                            </g>

                            <g class="scene sceneFix">
                                <path d="M108 342c52-94 130-150 222-150 78 0 144 40 186 104" stroke="url(#v1)" stroke-width="2" opacity=".66"/>
                            </g>

                            <g class="scene sceneThink">
                                <path d="M102 334c44-88 120-140 212-140 74 0 138 38 178 98" stroke="url(#v1)" stroke-width="2" opacity=".66"/>
                            </g>

                            <g class="scene sceneCelebrate">
                                <path d="M96 322c44-82 116-130 202-130 74 0 138 34 184 90" stroke="url(#v1)" stroke-width="2" opacity=".74"/>
                            </g>

                            <g class="scene sceneOops">
                                <path d="M110 338c48-90 126-144 220-144 74 0 140 38 186 100" stroke="url(#v1)" stroke-width="2" opacity=".66"/>
                            </g>

                            <g class="scene sceneAnalyze">
                                <g opacity=".9">
                                    <path d="M84 356c0-18 14-32 32-32h88c18 0 32 14 32 32v62H84v-62Z" fill="rgba(255,255,255,.18)"/>
                                    <path d="M84 356c0-18 14-32 32-32h88c18 0 32 14 32 32v62H84v-62Z" stroke="rgba(255,255,255,.24)" stroke-width="2" opacity=".92"/>
                                    <path d="M98 352c0-10 8-18 18-18h60c10 0 18 8 18 18v34H98v-34Z" fill="rgba(10,18,32,.55)" opacity=".85"/>
                                    <path d="M108 378l18-18 18 14 18-22 18 26" stroke="rgba(96,165,250,.85)" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" opacity=".9"/>
                                    <circle cx="118" cy="420" r="5" fill="rgba(96,165,250,.55)"/>
                                    <circle cx="140" cy="420" r="5" fill="rgba(255,255,255,.35)"/>
                                    <circle cx="162" cy="420" r="5" fill="rgba(124,58,237,.45)"/>
                                </g>
                            </g>

                            <g class="scene sceneFix">
                                <g class="gearWork" opacity=".7">
                                    <path d="M430 250l12 6 10-8 12 10-6 12 10 10 14-2 4 15-12 6v14l12 6-4 15-14-2-10 10 6 12-12 10-10-8-12 6-6-12h-14l-6 12-12-6-10 8-12-10 6-12-10-10-14 2-4-15 12-6v-14l-12-6 4-15 14 2 10-10-6-12 12-10 10 8 12-6 6 12h14l6-12Z" fill="rgba(255,255,255,.62)" opacity=".28"/>
                                    <circle cx="430" cy="296" r="26" fill="rgba(255,255,255,.30)"/>
                                    <circle cx="430" cy="296" r="12" stroke="rgba(255,255,255,.52)" stroke-width="8" opacity=".34"/>
                                </g>
                            </g>

                            <g class="scene sceneOops">
                                <g class="gearDrop" opacity=".78">
                                    <path d="M416 252l12 6 10-8 12 10-6 12 10 10 14-2 4 15-12 6v14l12 6-4 15-14-2-10 10 6 12-12 10-10-8-12 6-6-12h-14l-6 12-12-6-10 8-12-10 6-12-10-10-14 2-4-15 12-6v-14l-12-6 4-15 14 2 10-10-6-12 12-10 10 8 12-6 6 12h14l6-12Z" fill="rgba(255,255,255,.62)" opacity=".28"/>
                                    <circle cx="416" cy="298" r="24" fill="rgba(255,255,255,.30)"/>
                                    <circle cx="416" cy="298" r="11" stroke="rgba(255,255,255,.52)" stroke-width="7" opacity=".34"/>
                                </g>
                            </g>

                            <g class="legs" opacity=".96">
                                <path d="M210 424c0-26 20-48 46-48h8c26 0 46 22 46 48v26c0 18-14 32-32 32h-36c-18 0-32-14-32-32v-26Z" fill="url(#b0)" opacity=".92"/>
                                <path d="M214 468c0-14 12-26 26-26h40c14 0 26 12 26 26v14c0 12-10 22-22 22h-48c-12 0-22-10-22-22v-14Z" fill="rgba(37,99,235,.78)" opacity=".62"/>
                                <path d="M318 424c0-26 20-48 46-48h8c26 0 46 22 46 48v26c0 18-14 32-32 32h-36c-18 0-32-14-32-32v-26Z" fill="url(#b0)" opacity=".92"/>
                                <path d="M322 468c0-14 12-26 26-26h40c14 0 26 12 26 26v14c0 12-10 22-22 22h-48c-12 0-22-10-22-22v-14Z" fill="rgba(37,99,235,.78)" opacity=".62"/>
                                <path d="M196 502c0-14 12-26 26-26h70c14 0 26 12 26 26v8H196v-8Z" fill="rgba(96,165,250,.85)" opacity=".55"/>
                                <path d="M304 502c0-14 12-26 26-26h70c14 0 26 12 26 26v8H304v-8Z" fill="rgba(96,165,250,.85)" opacity=".55"/>
                            </g>

                            <g class="body">
                                <path d="M154 332c0-70 50-126 110-126h0c60 0 110 56 110 126v38c0 48-40 88-88 88h-44c-48 0-88-40-88-88v-38Z" fill="url(#b0)" opacity=".96"/>
                                <path d="M154 332c0-70 50-126 110-126h0c60 0 110 56 110 126v38c0 48-40 88-88 88h-44c-48 0-88-40-88-88v-38Z" stroke="var(--botStroke)" stroke-width="2" opacity=".9"/>
                                <path d="M192 334c0-50 36-90 78-90s78 40 78 90v14c0 34-28 62-62 62h-32c-34 0-62-28-62-62v-14Z" fill="rgba(15,23,42,.06)" opacity=".85"/>
                                <path d="M206 248c22-22 48-34 74-34s52 12 74 34c-10 58-44 102-74 102s-64-44-74-102Z" fill="rgba(37,99,235,.78)" opacity=".82"/>
                                <path d="M214 260c18-18 40-28 66-28s48 10 66 28c-10 48-38 84-66 84s-56-36-66-84Z" fill="rgba(96,165,250,.82)" opacity=".45"/>
                                <path d="M228 264c0-12 10-22 22-22h40c12 0 22 10 22 22v8c0 12-10 22-22 22h-40c-12 0-22-10-22-22v-8Z" fill="rgba(96,165,250,.22)" opacity=".9"/>
                                <path d="M236 268h68" stroke="rgba(255,255,255,.38)" stroke-width="3" stroke-linecap="round" opacity=".8"/>
                            </g>

                            <g class="head">
                                <g class="antenna" opacity=".95">
                                    <path d="M316 78c16-26 46-30 62-10" stroke="rgba(96,165,250,.65)" stroke-width="6" stroke-linecap="round"/>
                                    <circle class="antennaOrb" cx="382" cy="70" r="12" fill="rgba(96,165,250,.95)" opacity=".9" filter="url(#glow)"/>
                                    <circle cx="382" cy="70" r="6" fill="rgba(255,255,255,.78)" opacity=".55"/>
                                </g>
                                <path d="M164 152c0-48 42-86 96-86s96 38 96 86v72c0 42-36 76-80 76h-32c-44 0-80-34-80-76v-72Z" fill="url(#b0)"/>
                                <path d="M164 152c0-48 42-86 96-86s96 38 96 86v72c0 42-36 76-80 76h-32c-44 0-80-34-80-76v-72Z" stroke="var(--botStroke)" stroke-width="2" opacity=".9"/>
                                <path d="M172 156c0-44 38-80 88-80s88 36 88 80v64c0 38-32 68-72 68h-32c-40 0-72-30-72-68v-64Z" stroke="rgba(255,255,255,.18)" stroke-width="6" opacity=".55"/>
                                <path d="M192 152c0-18 18-34 40-34h56c22 0 40 16 40 34v28c0 18-18 34-40 34h-56c-22 0-40-16-40-34v-28Z" fill="rgba(2,6,14,.92)" opacity=".98"/>
                                <path d="M192 152c0-18 18-34 40-34h56c22 0 40 16 40 34v28c0 18-18 34-40 34h-56c-22 0-40-16-40-34v-28Z" fill="url(#px)" opacity=".14"/>
                                <path class="botGlow" d="M194 154c0-18 18-34 40-34h52c22 0 40 16 40 34v24c0 18-18 34-40 34h-52c-22 0-40-16-40-34v-24Z" fill="url(#v0)" opacity=".32" filter="url(#glow)"/>

                                <g class="eyes" opacity=".98">
                                    <circle class="eyeDot" cx="238" cy="166" r="9.5" fill="rgba(96,165,250,.96)" filter="url(#glow)"/>
                                    <circle class="eyeDot" cx="282" cy="166" r="9.5" fill="rgba(96,165,250,.96)" filter="url(#glow)"/>
                                </g>
                            </g>

                            <g class="scarf" opacity=".95">
                                <path d="M200 248c22-18 46-28 72-28s50 10 72 28c-8 18-28 30-50 30h-44c-22 0-42-12-50-30Z" fill="rgba(37,99,235,.68)" opacity=".82"/>
                                <path class="scarfTail" d="M322 262c34 8 58 28 76 50 14 18 10 40-8 48-20 8-42-10-56-32-14-22-20-44-12-66Z" fill="rgba(96,165,250,.72)" opacity=".72"/>
                                <path class="scarfTail" d="M330 272c26 10 44 26 56 44 10 14 4 28-10 32-16 4-30-10-40-24-10-14-14-30-6-52Z" fill="rgba(255,255,255,.28)" opacity=".45"/>
                            </g>

                            <g class="armL arm">
                                <path d="M156 322c-24 10-44 36-44 60 0 20 12 36 28 40l52-12c10-2 14-12 12-22l-10-40c-4-16-20-22-38-26Z" fill="url(#b0)" opacity=".94"/>
                                <path d="M140 412c-10 4-16 14-14 24l6 22c2 10 12 16 22 14l38-8c12-2 18-14 14-26l-10-22c-8-18-30-14-56-4Z" fill="rgba(255,255,255,.84)" opacity=".7"/>
                                <path d="M148 430l30-7" stroke="rgba(15,23,42,.18)" stroke-width="3" stroke-linecap="round" opacity=".55"/>
                            </g>

                            <g class="armR arm">
                                <path d="M364 322c24 10 44 36 44 60 0 20-12 36-28 40l-52-12c-10-2-14-12-12-22l10-40c4-16 20-22 38-26Z" fill="url(#b0)" opacity=".94"/>
                                <g class="scene sceneTyping" opacity=".95">
                                    <path d="M404 372c-10-8-24-8-34 0l-18 14 18 18 22-8c12-4 18-18 12-24Z" fill="rgba(255,255,255,.82)" opacity=".65"/>
                                    <path d="M358 390l18-12" stroke="rgba(15,23,42,.18)" stroke-width="3" stroke-linecap="round" opacity=".5"/>
                                </g>
                                <g class="scene sceneFix" opacity=".95">
                                    <path d="M404 350l-30 24 18 20 34-12c12-4 16-18 10-32l-6-12Z" fill="rgba(255,255,255,.82)" opacity=".65"/>
                                    <path d="M380 372l40-30" stroke="rgba(15,23,42,.18)" stroke-width="3" stroke-linecap="round" opacity=".5"/>
                                    <g class="sparkFx" opacity=".95">
                                        <path d="M418 332l8 16 18 8-18 8-8 16-8-16-18-8 18-8 8-16Z" fill="rgba(96,165,250,.78)"/>
                                        <path d="M446 350l5 10 11 5-11 5-5 10-5-10-11-5 11-5 5-10Z" fill="rgba(124,58,237,.58)"/>
                                    </g>
                                </g>
                                <g class="scene sceneThink" opacity=".9">
                                    <path d="M402 372c-12-10-28-8-38 4l-10 12 18 18 20-8c12-4 18-18 10-26Z" fill="rgba(255,255,255,.82)" opacity=".6"/>
                                </g>
                                <g class="scene sceneCelebrate" opacity=".9">
                                    <path d="M406 356l-22 18 16 18 26-10c12-4 16-18 10-26l-4-6Z" fill="rgba(255,255,255,.82)" opacity=".6"/>
                                </g>
                                <g class="scene sceneOops" opacity=".9">
                                    <path d="M404 372c-12-10-28-8-38 4l-10 12 18 18 20-8c12-4 18-18 10-26Z" fill="rgba(255,255,255,.82)" opacity=".6"/>
                                </g>
                            </g>

                            <g class="scene sceneTyping" opacity=".96">
                                <path d="M108 374c0-18 14-32 32-32h240c18 0 32 14 32 32v82H108v-82Z" fill="url(#lp0)"/>
                                <path d="M108 374c0-18 14-32 32-32h240c18 0 32 14 32 32v82H108v-82Z" stroke="rgba(255,255,255,.16)" stroke-width="2" opacity=".85"/>
                                <path d="M130 372c0-12 10-22 22-22h196c12 0 22 10 22 22v52H130v-52Z" fill="rgba(10,18,32,.58)" opacity=".9"/>
                                <g transform="translate(152 370)" opacity=".92">
                                    <rect x="0" y="0" width="216" height="62" rx="14" fill="rgba(10,18,32,.55)" opacity=".20"/>
                                    <rect class="codeLine" x="0" y="12" width="152" height="6" rx="3" fill="rgba(96,165,250,.95)"/>
                                    <rect class="codeLine d2" x="0" y="28" width="178" height="6" rx="3" fill="rgba(255,255,255,.62)"/>
                                    <rect class="codeLine d3" x="0" y="44" width="126" height="6" rx="3" fill="rgba(124,58,237,.72)"/>
                                </g>
                                <path d="M168 470c0-10 8-18 18-18h150c10 0 18 8 18 18v10H168v-10Z" fill="rgba(255,255,255,.18)" opacity=".55"/>
                            </g>

                            <g class="scene sceneThink" opacity=".85">
                                <g opacity=".85">
                                    <path d="M390 86c0-14 12-26 26-26h12c14 0 26 12 26 26v10c0 14-12 26-26 26h-12c-14 0-26-12-26-26V86Z" fill="rgba(255,255,255,.10)"/>
                                    <path d="M400 90h38" stroke="rgba(96,165,250,.65)" stroke-width="4" stroke-linecap="round"/>
                                    <path d="M404 108h30" stroke="rgba(124,58,237,.55)" stroke-width="4" stroke-linecap="round"/>
                                    <circle cx="406" cy="128" r="7" fill="rgba(96,165,250,.55)"/>
                                    <circle cx="430" cy="128" r="7" fill="rgba(255,255,255,.35)"/>
                                </g>
                            </g>

                            <g class="scene sceneCelebrate" opacity=".95">
                                <g class="confetti" opacity=".9">
                                    <path d="M156 114l12 8-10 14-12-8 10-14Z" fill="rgba(96,165,250,.55)"/>
                                    <path d="M200 92l10 6-8 12-10-6 8-12Z" fill="rgba(124,58,237,.55)"/>
                                    <path d="M332 92l10 6-8 12-10-6 8-12Z" fill="rgba(255,255,255,.45)"/>
                                    <path d="M368 114l12 8-10 14-12-8 10-14Z" fill="rgba(96,165,250,.45)"/>
                                </g>
                            </g>
                        </g>
                    </svg>
                </div>

                <h1><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></h1>
                <p class="msg"><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></p>

                <div class="count" id="countdown" data-enabled="<?php echo $countdownEnabled ? '1' : '0'; ?>" data-target="<?php echo htmlspecialchars($reopenAtIso, ENT_QUOTES, 'UTF-8'); ?>">
                    <small>Disponible nuevamente en:</small>
                    <div class="time" id="timeValue">--</div>
                    <small id="timeHint"></small>
                </div>

                <div class="footer">© <?php echo date('Y'); ?> Sistema Actitudinal</div>
            </div>
        </section>
    </div>

    <script>
        (function () {
            var el = document.getElementById('countdown');
            if (!el) return;

            var enabled = el.getAttribute('data-enabled') === '1';
            var targetRaw = el.getAttribute('data-target') || '';
            if (!enabled || !targetRaw) return;

            var target = new Date(targetRaw);
            if (isNaN(target.getTime())) return;

            el.classList.add('is-on');

            var valueEl = document.getElementById('timeValue');
            var hintEl = document.getElementById('timeHint');

            var pad2 = function (n) { return (n < 10 ? '0' : '') + n; };

            var tick = function () {
                var now = new Date();
                var diff = Math.max(0, target.getTime() - now.getTime());
                var totalSec = Math.floor(diff / 1000);
                var days = Math.floor(totalSec / 86400);
                var hours = Math.floor((totalSec % 86400) / 3600);
                var mins = Math.floor((totalSec % 3600) / 60);
                var secs = totalSec % 60;

                if (totalSec <= 0) {
                    valueEl.textContent = 'Estamos reanudando el servicio';
                    hintEl.textContent = '';
                    return;
                }

                if (days > 0) {
                    valueEl.textContent = days + ' días ' + pad2(hours) + ' horas ' + pad2(mins) + ' minutos';
                    hintEl.textContent = 'Tiempo aproximado';
                    return;
                }

                valueEl.textContent = pad2(hours) + ' horas ' + pad2(mins) + ' minutos ' + pad2(secs) + ' segundos';
                hintEl.textContent = 'Actualización en tiempo real';
            };

            tick();
            setInterval(tick, 1000);
        })();

        (function () {
            var stage = document.getElementById('botStage');
            if (!stage) return;

            var statusEl = document.getElementById('botStatus');
            var scenes = [
                { key: 'typing', label: 'Compilando mejoras y escribiendo código' },
                { key: 'analyze', label: 'Analizando logs y revisando métricas' },
                { key: 'fix', label: 'Ajustando engranajes y aplicando parches' },
                { key: 'think', label: 'Pensando una solución elegante' },
                { key: 'celebrate', label: '¡Un módulo quedó perfecto! Volviendo al trabajo' }
            ];

            var i = 0;
            var lastKey = '';

            var setState = function (key, label) {
                stage.setAttribute('data-state', key);
                stage.style.setProperty('--blink', '0');
                stage.style.setProperty('--eyeDX', '0px');
                stage.style.setProperty('--eyeDY', '0px');
                if (statusEl && label) statusEl.textContent = label;
                lastKey = key;
            };

            var pickNext = function () {
                var roll = Math.random();
                if (roll < 0.16 && lastKey !== 'oops') return { key: 'oops', label: 'Ups… eso no era. Reintentando con estilo' };
                var item = scenes[i % scenes.length];
                i += 1;
                return item;
            };

            var schedule = function () {
                var item = pickNext();
                setState(item.key, item.label);

                var base = 4200;
                if (item.key === 'celebrate') base = 2300;
                if (item.key === 'oops') base = 2600;
                window.setTimeout(schedule, base);
            };

            var blink = function (doubleBlink) {
                stage.style.setProperty('--blink', '1');
                window.setTimeout(function () {
                    stage.style.setProperty('--blink', '0');
                    if (!doubleBlink) return;
                    window.setTimeout(function () {
                        stage.style.setProperty('--blink', '1');
                        window.setTimeout(function () { stage.style.setProperty('--blink', '0'); }, 110);
                    }, 140);
                }, 110);
            };

            var blinkLoop = function () {
                var s = stage.getAttribute('data-state') || 'typing';
                var base = 2200;
                if (s === 'wave') base = 1800;
                if (s === 'think') base = 1700;
                if (s === 'analyze') base = 2000;
                if (s === 'fix') base = 2400;
                if (s === 'celebrate') base = 1900;
                if (s === 'oops') base = 1500;
                var jitter = Math.floor(Math.random() * 1100);
                window.setTimeout(function () {
                    blink(Math.random() < 0.12);
                    blinkLoop();
                }, base + jitter);
            };

            var gazeLoop = function () {
                var s = stage.getAttribute('data-state') || 'typing';
                var max = 2;
                var base = 900;
                if (s === 'wave') { max = 2; base = 820; }
                if (s === 'typing') { max = 2; base = 980; }
                if (s === 'analyze') { max = 3; base = 720; }
                if (s === 'think') { max = 3; base = 820; }
                if (s === 'fix') { max = 2; base = 980; }
                if (s === 'celebrate') { max = 2; base = 760; }
                if (s === 'oops') { max = 4; base = 640; }

                var dx = Math.round((Math.random() * 2 - 1) * max);
                var dy = Math.round((Math.random() * 2 - 1) * Math.max(1, max - 1));
                stage.style.setProperty('--eyeDX', dx + 'px');
                stage.style.setProperty('--eyeDY', dy + 'px');

                window.setTimeout(function () {
                    stage.style.setProperty('--eyeDX', '0px');
                    stage.style.setProperty('--eyeDY', '0px');
                }, 320);

                var jitter = Math.floor(Math.random() * 650);
                window.setTimeout(gazeLoop, base + jitter);
            };

            setState('wave', '¡Hola! Ajustando herramientas y preparando el entorno');
            window.setTimeout(schedule, 2300);
            blinkLoop();
            gazeLoop();
        })();
    </script>
</body>
</html>
