<?php
///
require_once __DIR__ . "/includes/sesion.php";
exigir_bibliotecario();
require_once __DIR__ . "/config/conexion.php";

/** @var mysqli $conexion */
if (!isset($conexion) || !($conexion instanceof mysqli)) {
    die("No se pudo establecer la conexión con la base de datos.");
}

$pagina_activa = "datos_biblioteca_inicio.php";
$error = "";
$mensaje = $_SESSION["mensaje_inicio"] ?? "";
unset($_SESSION["mensaje_inicio"]);
$id_bibliotecario = (int) ($_SESSION["id_bibliotecario"] ?? 0);

if (empty($_SESSION["csrf_inicio"])) {
    $_SESSION["csrf_inicio"] = bin2hex(random_bytes(32));
}

$claves = [];
foreach (["servicio" => 3, "paso" => 4] as $tipo => $cantidad) {
    for ($i = 1; $i <= $cantidad; $i++) {
        $claves[] = $tipo . "_" . $i . "_titulo";
        $claves[] = $tipo . "_" . $i . "_descripcion";
    }
}
$datos = array_fill_keys($claves, "");
$fecha = "";
$usuario = "";
$carga_correcta = false;
$limite = 255;

try {
    $resultado = mysqli_query($conexion, "SELECT CHARACTER_MAXIMUM_LENGTH AS limite
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tblconfiguracion'
        AND COLUMN_NAME = 'valor'");
    if ($resultado === false) {
        throw new RuntimeException("No se pudo consultar la estructura.");
    }
    $columna = mysqli_fetch_assoc($resultado);
    mysqli_free_result($resultado);
    $limite = (int) ($columna["limite"] ?? 0);
    if ($limite < 19) {
        throw new RuntimeException("La columna valor en tblconfiguracion no tiene capacidad suficiente.");
    }

    $resultado = mysqli_query($conexion, "SELECT clave, valor FROM tblconfiguracion");
    if ($resultado === false) {
        throw new RuntimeException("Error de consulta.");
    }
    $id_actualizador = 0;
    while ($fila = mysqli_fetch_assoc($resultado)) {
        $clave = $fila["clave"];
        if (array_key_exists($clave, $datos)) {
            $datos[$clave] = $fila["valor"];
        } elseif ($clave === "inicio_fecha_actualizada") {
            $fecha = $fila["valor"];
        } elseif ($clave === "inicio_id_bibliotecario") {
            $id_actualizador = (int) $fila["valor"];
        }
    }
    mysqli_free_result($resultado);

    if ($id_actualizador > 0) {
        $consulta = mysqli_prepare($conexion, "SELECT usuario FROM tblbibliotecario WHERE id_bibliotecario = ?");
        if ($consulta && mysqli_stmt_bind_param($consulta, "i", $id_actualizador) && mysqli_stmt_execute($consulta)) {
            mysqli_stmt_bind_result($consulta, $usuario_bd);
            if (mysqli_stmt_fetch($consulta)) {
                $usuario = $usuario_bd;
            }
            mysqli_stmt_close($consulta);
        }
    }
    $carga_correcta = true;
} catch (Exception $e) {
    error_log("Inicio: " . $e->getMessage());
    $error = "No se pudo consultar la configuración del inicio.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $carga_correcta) {
    $token = $_POST["csrf"] ?? "";
    if (!is_string($token) || !hash_equals($_SESSION["csrf_inicio"], $token) || $id_bibliotecario <= 0) {
        $error = "El formulario o la sesión no son válidos.";
    } else {
        $apartado = $_POST["apartado"] ?? "";
        $registros = [];
        if (!is_string($apartado) || !preg_match('/^(servicio_[1-3]|paso_[1-4])$/D', $apartado)) {
            $error = "Apartado no válido.";
        } else {
            foreach (["titulo", "descripcion"] as $campo) {
                $valor = $_POST[$campo] ?? null;
                if (!is_string($valor) || trim($valor) === "" || mb_strlen(trim($valor), "UTF-8") > $limite) {
                    $error = "Completa los campos sin superar la longitud permitida (" . $limite . " caracteres).";
                    break;
                }
                $registros[$apartado . "_" . $campo] = trim($valor);
                $datos[$apartado . "_" . $campo] = trim($valor);
            }
        }

        if ($error === "") {
            $transaccion = false;
            try {
                if (!mysqli_begin_transaction($conexion)) {
                    throw new RuntimeException("Error al iniciar la transacción.");
                }
                $transaccion = true;

                $resultado = mysqli_query($conexion, "SELECT NOW() AS fecha");
                $fecha_servidor = mysqli_fetch_assoc($resultado)["fecha"];
                mysqli_free_result($resultado);

                $registros["inicio_fecha_actualizada"] = $fecha_servidor;
                $registros["inicio_id_bibliotecario"] = (string) $id_bibliotecario;

                $sql = "INSERT INTO tblconfiguracion (clave, valor) VALUES (?, ?)
                        ON DUPLICATE KEY UPDATE valor = VALUES(valor)";
                $consulta = mysqli_prepare($conexion, $sql);
                if (!$consulta || !mysqli_stmt_bind_param($consulta, "ss", $clave, $valor)) {
                    throw new RuntimeException("Error al preparar la consulta.");
                }
                foreach ($registros as $clave => $valor) {
                    if (!mysqli_stmt_execute($consulta) || mysqli_warning_count($conexion) > 0) {
                        throw new RuntimeException("Error al guardar la configuración.");
                    }
                }
                mysqli_stmt_close($consulta);

                if (!mysqli_commit($conexion)) {
                    throw new RuntimeException("Error al confirmar los cambios.");
                }
                $_SESSION["mensaje_inicio"] = "Los cambios se guardaron correctamente.";
                header("Location: datos_biblioteca_inicio.php");
                exit;
            } catch (Exception $e) {
                if ($transaccion) {
                    mysqli_rollback($conexion);
                }
                error_log("Inicio: " . $e->getMessage());
                $error = "No se pudieron guardar los cambios. Revisa la base de datos.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Contenido del inicio - Datos de la biblioteca</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />

        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/bibliotecario.css?v=<?= is_readable(__DIR__ . '/css/bibliotecario.css') ? filemtime(__DIR__ . '/css/bibliotecario.css') : '1' ?>" />
        <link rel="stylesheet" href="./css/datos_biblioteca.css?v=<?= is_readable(__DIR__ . '/css/datos_biblioteca.css') ? filemtime(__DIR__ . '/css/datos_biblioteca.css') : '1' ?>" />
        <style id="estilos-submodulos-inicio">
        .contenido-submodulo {
            border: 1px solid #dce5e1;
            border-radius: 12px;
            background: #fff;
            overflow: hidden;
            margin-top: 14px;
        }
        .contenido-submodulo-encabezado {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 15px 18px;
            color: #124f37;
            font-weight: 600;
            cursor: pointer;
            list-style: none;
        }
        .contenido-submodulo-encabezado::-webkit-details-marker {
            display: none;
        }
        .contenido-submodulo[open] > .contenido-submodulo-encabezado {
            background: #e6f4ed;
            border-bottom: 1px solid #dce5e1;
        }
        .contenido-submodulo-flecha {
            width: 18px;
            height: 18px;
            flex: 0 0 auto;
            transition: transform .2s ease;
        }
        .contenido-submodulo[open] .contenido-submodulo-flecha {
            transform: rotate(180deg);
        }
        .contenido-submodulo-cuerpo {
            padding: 18px;
        }
        .contenido-submodulo-cuerpo .repeat-row {
            border: 0;
            margin: 0;
            padding: 0;
        }
        .contenido-submodulo-cuerpo .row-head {
            margin-bottom: 12px;
        }
</style>
    </head>

    <body>
        <svg xmlns="http://www.w3.org/2000/svg" style="display: none">
            <symbol id="i-clipboard-list" viewBox="0 0 24 24"><rect width="8" height="4" x="8" y="2" rx="1" ry="1" /><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" /><path d="M12 11h4" /><path d="M12 16h4" /><path d="M8 11h.01" /><path d="M8 16h.01" /></symbol>
            <symbol id="i-book-open" viewBox="0 0 24 24"><path d="M12 7v14" /><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" /></symbol>
            <symbol id="i-layout-dashboard" viewBox="0 0 24 24"><rect width="7" height="9" x="3" y="3" rx="1" /><rect width="7" height="5" x="14" y="3" rx="1" /><rect width="7" height="9" x="14" y="12" rx="1" /><rect width="7" height="5" x="3" y="16" rx="1" /></symbol>
            <symbol id="i-building" viewBox="0 0 24 24"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" /><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2" /><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2" /><path d="M10 6h4" /><path d="M10 10h4" /><path d="M10 14h4" /><path d="M10 18h4" /></symbol>
            <symbol id="i-lock" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2" ry="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" /></symbol>
            <symbol id="i-log-out" viewBox="0 0 24 24"><path d="m16 17 5-5-5-5" /><path d="M21 12H9" /><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /></symbol>
            <symbol id="i-user" viewBox="0 0 24 24"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></symbol>
            <symbol id="i-bell" viewBox="0 0 24 24"><path d="M3 20a1 1 0 0 1-1-1v-1a1 1 0 0 1 1-1h18a1 1 0 0 1 1 1v1a1 1 0 0 1-1 1Z" /><path d="M20 16a8 8 0 1 0-16 0" /><path d="M12 4v4" /><path d="M10 4h4" /></symbol>
            <symbol id="i-list-ordered" viewBox="0 0 24 24"><path d="M10 12h11" /><path d="M10 18h11" /><path d="M10 6h11" /><path d="M4 10h2" /><path d="M4 6h1v4" /><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1" /></symbol>
            <symbol id="i-chevron-right" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6" /></symbol>
        </svg>

        <div class="admin-layout">
            <?php include __DIR__ . "/includes/sidebar_bibliotecario.php"; ?>

            <main class="admin-main">
                <div class="admin-content">
                    <nav class="breadcrumb-line" aria-label="Ruta de navegación">
                        <a href="datos_biblioteca.php">Datos de la biblioteca</a>
                        <svg class="icon"><use href="#i-chevron-right" /></svg>
                        <span>Contenido del inicio</span>
                    </nav>
                    <h1 class="page-title">Contenido del inicio</h1>
                    <p class="page-subtitle">
                        Edita las tarjetas de servicios y los pasos para reservar que se muestran en el inicio público.
                    </p>

                    <?php if ($error !== ""): ?>
                        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></div>
                    <?php endif; ?>
                    <?php if ($mensaje !== ""): ?>
                        <div class="alert alert-success" role="status"><?= htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></div>
                    <?php endif; ?>

                    <div class="form-layout equal">
                        <!-- Columna izquierda -->
                        <div class="form-column">
                            <section class="form-card">
                                <div class="card-header-row has-subtitle">
                                    <div class="card-icon">
                                        <svg class="icon"><use href="#i-bell" /></svg>
                                    </div>
                                    <div>
                                        <h2 class="card-title">Servicios</h2>
                                        <p class="card-subtitle">Tarjetas de la sección «Servicios de la biblioteca».</p>
                                    </div>
                                </div>

                                <div>
                                    <?php for ($i = 1; $i <= 3; $i++): ?>
                                        <details class="contenido-submodulo">

                                            <summary class="contenido-submodulo-encabezado">

                                                <span>Servicio 1</span>

                                                <svg class="icon contenido-submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>

                                            </summary>

                                            <div class="contenido-submodulo-cuerpo">
<form method="POST">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION["csrf_inicio"], ENT_QUOTES, "UTF-8") ?>">
                                                <input type="hidden" name="apartado" value="servicio_<?= $i ?>">
                                                <div class="row-head">
                                                    <span class="row-label">Servicio <?= $i ?></span>
                                                </div>
                                                <input
                                                    type="text"
                                                    name="titulo"
                                                    class="form-control mb-2"
                                                    maxlength="<?= $limite ?>"
                                                    placeholder="Título del servicio"
                                                    value="<?= htmlspecialchars((string) $datos["servicio_{$i}_titulo"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"
                                                    required
                                                />
                                                <input
                                                    type="text"
                                                    name="descripcion"
                                                    class="form-control"
                                                    maxlength="<?= $limite ?>"
                                                    placeholder="Descripción del servicio"
                                                    value="<?= htmlspecialchars((string) $datos["servicio_{$i}_descripcion"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"
                                                    required
                                                />
                                                <div class="actions-row mt-3">
                                                    <button type="submit" class="btn btn-primary-brand" <?= !$carga_correcta ? "disabled" : "" ?>>Guardar cambios</button>
                                                </div>
                                            </form>

                                            </div>

                                        </details>
                                    <?php endfor; ?>
                                </div>
                            </section>
                        </div>

                        <!-- Columna derecha -->
                        <div class="form-column">
                            <section class="form-card">
                                <div class="card-header-row has-subtitle">
                                    <div class="card-icon">
                                        <svg class="icon"><use href="#i-list-ordered" /></svg>
                                    </div>
                                    <div>
                                        <h2 class="card-title">Cómo reservar</h2>
                                        <p class="card-subtitle">
                                            Pasos de la sección «Cómo reservar tu libro». Las reservas se hacen desde la app móvil.
                                        </p>
                                    </div>
                                </div>

                                <div>
                                    <?php for ($i = 1; $i <= 4; $i++): ?>
                                        <details class="contenido-submodulo">

                                            <summary class="contenido-submodulo-encabezado">

                                                <span>Paso 1</span>

                                                <svg class="icon contenido-submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>

                                            </summary>

                                            <div class="contenido-submodulo-cuerpo">
<form method="POST">
                                                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION["csrf_inicio"], ENT_QUOTES, "UTF-8") ?>">
                                                <input type="hidden" name="apartado" value="paso_<?= $i ?>">
                                                <div class="row-head">
                                                    <span class="row-label">Paso <?= $i ?></span>
                                                </div>
                                                <input
                                                    type="text"
                                                    name="titulo"
                                                    class="form-control mb-2"
                                                    maxlength="<?= $limite ?>"
                                                    placeholder="Título del paso"
                                                    value="<?= htmlspecialchars((string) $datos["paso_{$i}_titulo"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"
                                                    required
                                                />
                                                <input
                                                    type="text"
                                                    name="descripcion"
                                                    class="form-control"
                                                    maxlength="<?= $limite ?>"
                                                    placeholder="Descripción del paso"
                                                    value="<?= htmlspecialchars((string) $datos["paso_{$i}_descripcion"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"
                                                    required
                                                />
                                                <div class="actions-row mt-3">
                                                    <button type="submit" class="btn btn-primary-brand" <?= !$carga_correcta ? "disabled" : "" ?>>Guardar cambios</button>
                                                </div>
                                            </form>

                                            </div>

                                        </details>
                                    <?php endfor; ?>
                                </div>
                            </section>

                            <div class="update-box">
                                <p class="label">Última actualización</p>
                                <p class="value">
                                    <?= htmlspecialchars(($fecha !== "" && strtotime($fecha) !== false ? date("d/m/Y, H:i", strtotime($fecha)) : "Sin registro") . ($usuario !== "" ? " · " . $usuario : ""), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                                </p>
                                <p class="note">La fecha, la hora y el usuario lo registra el sistema al guardar.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>

        <?php include __DIR__ . "/includes/iconos.php"; ?>
        <?php include __DIR__ . "/includes/iconos_catalogo.php"; ?>

        <script src="./js/bootstrap.bundle.min.js"></script>
        <script src="./js/ver_password.js"></script>
    </body>
</html>