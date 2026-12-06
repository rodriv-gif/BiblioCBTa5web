<?php
//////
require_once __DIR__ . "/includes/sesion.php";
exigir_bibliotecario();
require_once __DIR__ . "/config/conexion.php";

/** @var mysqli $conexion */
if (!isset($conexion) || !($conexion instanceof mysqli)) {
    die("No se pudo establecer la conexión con la base de datos.");
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$pagina_activa = "datos_biblioteca_preguntas.php";
$mensaje = $_SESSION["mensaje_preguntas"] ?? "";
unset($_SESSION["mensaje_preguntas"]);
$error = "";
$preguntasFaq = [];
$ultimaActualizacion = "Sin registro";
$cargaCorrecta = false;
$transaccion = false;
$id_bibliotecario = (int) ($_SESSION["id_bibliotecario"] ?? 0);

if (empty($_SESSION["csrf_preguntas"])) {
    $_SESSION["csrf_preguntas"] = bin2hex(random_bytes(32));
}

function hash_registro_faq(array $fila): string {
    $normalizado = array_map(static fn($v) => (string) ($v ?? ""), $fila);
    ksort($normalizado);
    return hash("sha256", json_encode($normalizado, JSON_UNESCAPED_UNICODE));
}

try {
    $columnas = mysqli_query($conexion, "SHOW COLUMNS FROM tblpreguntas_frecuentes");
    $tieneBibliotecario = false;
    while ($columna = mysqli_fetch_assoc($columnas)) {
        if ($columna["Field"] === "id_bibliotecario") {
            $tieneBibliotecario = true;
        }
    }
    mysqli_free_result($columnas);

    $sql = "SELECT id_pregunta_frecuente, pregunta, respuesta, orden, actualizado_en"
         . ($tieneBibliotecario ? ", id_bibliotecario" : "")
         . " FROM tblpreguntas_frecuentes ORDER BY orden, id_pregunta_frecuente";

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token = $_POST["csrf"] ?? "";
        $accion = $_POST["accion"] ?? "";
        $id = filter_var($_POST["id"] ?? null, FILTER_VALIDATE_INT);
        $titulo = $_POST["titulo"] ?? "";
        $contenido = $_POST["contenido"] ?? "";

        if (!is_string($token) || !hash_equals($_SESSION["csrf_preguntas"], $token) || $id_bibliotecario <= 0 || !in_array($accion, ["agregar", "editar", "eliminar"], true) || $id === false || ($accion === "agregar" ? $id !== 0 : $id <= 0)) {
            throw new RuntimeException("Formulario no válido.");
        }

        if ($accion !== "eliminar" && (!is_string($titulo) || !is_string($contenido) || trim($titulo) === "" || trim($contenido) === "" || mb_strlen(trim($titulo), "UTF-8") > 200 || mb_strlen(trim($contenido), "UTF-8") > 2000)) {
            throw new RuntimeException("Completa los campos dentro de los límites permitidos.");
        }

        $tituloLimpio = is_string($titulo) ? trim($titulo) : "";
        $contenidoLimpio = is_string($contenido) ? trim($contenido) : "";

        mysqli_begin_transaction($conexion);
        $transaccion = true;

        $resultado = mysqli_query($conexion, $sql . " FOR UPDATE");
        $filas = mysqli_fetch_all($resultado, MYSQLI_ASSOC);
        mysqli_free_result($resultado);
        $existentes = array_column($filas, null, "id_pregunta_frecuente");

        if ($accion === "agregar") {
            if (count($filas) >= 30) {
                throw new RuntimeException("Se alcanzó el límite de 30 registros.");
            }
            $orden = 1;
            foreach ($filas as $fila) {
                $orden = max($orden, (int) $fila["orden"] + 1);
            }
            $consulta = mysqli_prepare($conexion, "INSERT INTO tblpreguntas_frecuentes (pregunta, respuesta, orden, actualizado_en" . ($tieneBibliotecario ? ", id_bibliotecario" : "") . ") VALUES (?, ?, ?, NOW()" . ($tieneBibliotecario ? ", ?" : "") . ")");
            if ($tieneBibliotecario) {
                mysqli_stmt_bind_param($consulta, "ssii", $tituloLimpio, $contenidoLimpio, $orden, $id_bibliotecario);
            } else {
                mysqli_stmt_bind_param($consulta, "ssi", $tituloLimpio, $contenidoLimpio, $orden);
            }
        } else {
            if (!isset($existentes[$id]) || !is_string($_POST["revision"] ?? null) || !hash_equals(hash_registro_faq($existentes[$id]), $_POST["revision"])) {
                throw new RuntimeException("El registro cambió. Recarga la página e inténtalo de nuevo.");
            }
            if ($accion === "eliminar") {
                $consulta = mysqli_prepare($conexion, "DELETE FROM tblpreguntas_frecuentes WHERE id_pregunta_frecuente = ?");
                mysqli_stmt_bind_param($consulta, "i", $id);
            } else {
                $consulta = mysqli_prepare($conexion, "UPDATE tblpreguntas_frecuentes SET pregunta = ?, respuesta = ?, actualizado_en = NOW()" . ($tieneBibliotecario ? ", id_bibliotecario = ?" : "") . " WHERE id_pregunta_frecuente = ?");
                if ($tieneBibliotecario) {
                    mysqli_stmt_bind_param($consulta, "ssii", $tituloLimpio, $contenidoLimpio, $id_bibliotecario, $id);
                } else {
                    mysqli_stmt_bind_param($consulta, "ssi", $tituloLimpio, $contenidoLimpio, $id);
                }
            }
        }

        mysqli_stmt_execute($consulta);
        mysqli_stmt_close($consulta);
        mysqli_commit($conexion);
        $transaccion = false;

        $_SESSION["mensaje_preguntas"] = "Los cambios se guardaron correctamente.";
        header("Location: datos_biblioteca_preguntas.php");
        exit;
    }
} catch (Exception $e) {
    if ($transaccion) {
        mysqli_rollback($conexion);
        $transaccion = false;
    }
    error_log("Preguntas guardar: " . $e->getMessage());
    $error = $e instanceof mysqli_sql_exception ? "No se pudieron guardar las preguntas frecuentes." : $e->getMessage();
}

try {
    if (!isset($sql)) {
        throw new RuntimeException("No se pudo consultar la estructura de la tabla.");
    }
    $resultado = mysqli_query($conexion, $sql);
    $preguntasFaq = mysqli_fetch_all($resultado, MYSQLI_ASSOC);
    mysqli_free_result($resultado);

    $cargaCorrecta = true;
    $ultima = null;

    foreach ($preguntasFaq as $pregunta) {
        if (!empty($pregunta["actualizado_en"]) && ($ultima === null || $pregunta["actualizado_en"] > $ultima["actualizado_en"])) {
            $ultima = $pregunta;
        }
    }

    if ($ultima !== null) {
        $ultimaActualizacion = date("d/m/Y, H:i", strtotime($ultima["actualizado_en"]));
        if ($tieneBibliotecario && !empty($ultima["id_bibliotecario"])) {
            $consulta = mysqli_prepare($conexion, "SELECT usuario FROM tblbibliotecario WHERE id_bibliotecario = ?");
            $responsable = (int) $ultima["id_bibliotecario"];
            mysqli_stmt_bind_param($consulta, "i", $responsable);
            mysqli_stmt_execute($consulta);
            mysqli_stmt_bind_result($consulta, $usuario);
            if (mysqli_stmt_fetch($consulta)) {
                $ultimaActualizacion .= " · " . $usuario;
            }
            mysqli_stmt_close($consulta);
        }
    }
} catch (Exception $e) {
    error_log("Preguntas consulta: " . $e->getMessage());
    $error = "No se pudo consultar la información de preguntas frecuentes.";
    $cargaCorrecta = false;
}
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Preguntas frecuentes - Datos de la biblioteca</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />

        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/bibliotecario.css?v=<?= is_readable(__DIR__ . '/css/bibliotecario.css') ? filemtime(__DIR__ . '/css/bibliotecario.css') : '1' ?>" />
        <link rel="stylesheet" href="./css/datos_biblioteca.css?v=<?= is_readable(__DIR__ . '/css/datos_biblioteca.css') ? filemtime(__DIR__ . '/css/datos_biblioteca.css') : '1' ?>" />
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
            <symbol id="i-info" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" /><path d="M12 16v-4" /><path d="M12 8h.01" /></symbol>
            <symbol id="i-circle-help" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" /><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" /><path d="M12 17h.01" /></symbol>
            <symbol id="i-chevron-right" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6" /></symbol>
        </svg>

        <div class="admin-layout">
            <?php include __DIR__ . "/includes/sidebar_bibliotecario.php"; ?>

            <main class="admin-main">
                <div class="admin-content">
                    <nav class="breadcrumb-line" aria-label="Ruta de navegación">
                        <a href="datos_biblioteca.php">Datos de la biblioteca</a>
                        <svg class="icon"><use href="#i-chevron-right" /></svg>
                        <span>Preguntas frecuentes</span>
                    </nav>
                    <h1 class="page-title">Preguntas frecuentes</h1>
                    <p class="page-subtitle">Agrega, edita o elimina las preguntas que se muestran al público.</p>

                    <?php if ($error !== ""): ?>
                        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></div>
                    <?php endif; ?>
                    <?php if ($mensaje !== ""): ?>
                        <div class="alert alert-success" role="status"><?= htmlspecialchars($mensaje, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></div>
                    <?php endif; ?>
                    <?php if ($cargaCorrecta && count($preguntasFaq) === 0): ?>
                        <div class="alert alert-warning" role="alert">
                            Todavía no hay preguntas frecuentes registradas. Agrega una pregunta para comenzar.
                        </div>
                    <?php endif; ?>

                    <div class="form-layout">
                        <!-- Columna izquierda -->
                        <div class="form-column">
                            <section class="form-card">
                                <div class="card-header-row has-subtitle">
                                    <div class="card-icon">
                                        <svg class="icon"><use href="#i-circle-help" /></svg>
                                    </div>
                                    <div>
                                        <h2 class="card-title">Preguntas y respuestas</h2>
                                        <p class="card-subtitle">Escribe cada pregunta con su respuesta.</p>
                                    </div>
                                </div>

                                <button type="button" class="btn-add mb-3" id="agregar" <?= !$cargaCorrecta ? "disabled" : "" ?>>+ Agregar pregunta</button>

                                <form method="POST" id="nuevo" hidden class="repeat-row">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars((string) $_SESSION["csrf_preguntas"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                                    <input type="hidden" name="id" value="0">
                                    <input type="hidden" name="accion" value="agregar">
                                    <label class="field-label" for="nuevo-titulo">Pregunta</label>
                                    <input id="nuevo-titulo" name="titulo" class="form-control mb-2" maxlength="200" required>
                                    <label class="field-label" for="nuevo-contenido">Respuesta</label>
                                    <textarea id="nuevo-contenido" name="contenido" class="form-control" rows="3" maxlength="2000" required></textarea>
                                    <div class="actions-row mt-3">
                                        <button type="button" class="btn btn-secondary-brand" onclick="this.form.reset(); this.form.hidden=true;">Cancelar</button>
                                        <button type="submit" class="btn btn-primary-brand">Guardar</button>
                                    </div>
                                </form>

                                <?php foreach ($preguntasFaq as $fila): ?>
                                    <details class="repeat-row editor-registro">
                                        <summary>
                                            <span><?= htmlspecialchars((string) $fila["pregunta"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></span>
                                            <span class="editar-label">Editar</span>
                                        </summary>
                                        <form method="POST" class="mt-3">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars((string) $_SESSION["csrf_preguntas"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                                            <input type="hidden" name="id" value="<?= (int) $fila["id_pregunta_frecuente"] ?>">
                                            <input type="hidden" name="revision" value="<?= hash_registro_faq($fila) ?>">
                                            <label class="field-label">Pregunta
                                                <input name="titulo" class="form-control mb-2" maxlength="200" value="<?= htmlspecialchars((string) $fila["pregunta"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>" required>
                                            </label>
                                            <label class="field-label">Respuesta
                                                <textarea name="contenido" class="form-control" rows="3" maxlength="2000" required><?= htmlspecialchars((string) $fila["respuesta"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></textarea>
                                            </label>
                                            <div class="actions-row mt-3">
                                                <button type="submit" name="accion" value="eliminar" class="btn btn-danger-soft" formnovalidate onclick="return confirm('¿Eliminar este registro?')">Eliminar</button>
                                                <button type="button" class="btn btn-secondary-brand" onclick="this.form.reset(); this.closest('details').open=false;">Cancelar</button>
                                                <button type="submit" name="accion" value="editar" class="btn btn-primary-brand">Guardar cambios</button>
                                            </div>
                                        </form>
                                    </details>
                                <?php endforeach; ?>
                            </section>
                        </div>

                        <!-- Columna derecha -->
                        <div class="form-column">
                            <section class="form-card">
                                <div class="card-header-row">
                                    <div class="card-icon">
                                        <svg class="icon"><use href="#i-info" /></svg>
                                    </div>
                                    <h2 class="card-title">Cómo se muestra</h2>
                                </div>
                                <ul class="help-list">
                                    <li>
                                        <svg class="icon"><use href="#i-info" /></svg>
                                        <span>Todas las preguntas aparecen en la página «Preguntas frecuentes», junto con su buscador.</span>
                                    </li>
                                    <li>
                                        <svg class="icon"><use href="#i-info" /></svg>
                                        <span>Se muestran en el mismo orden en que las escribes aquí.</span>
                                    </li>
                                </ul>
                            </section>

                            <div class="update-box">
                                <p class="label">Última actualización</p>
                                <p class="value"><?= htmlspecialchars((string) $ultimaActualizacion, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></p>
                                <p class="note">La fecha se actualiza al guardar las preguntas frecuentes.</p>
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
        <script>
            document.getElementById('agregar').addEventListener('click', function () {
                const f = document.getElementById('nuevo');
                f.hidden = false;
                f.querySelector('input[name=titulo]').focus();
            });
            document.querySelectorAll('.editor-registro').forEach(function (d) {
                d.addEventListener('toggle', function () {
                    if (d.open) {
                        document.querySelectorAll('.editor-registro[open]').forEach(function (o) {
                            if (o !== d) o.open = false;
                        });
                    }
                });
            });
        </script>
    </body>
</html>