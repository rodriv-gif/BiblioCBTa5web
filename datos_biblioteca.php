<?php
/////
require_once __DIR__ . "/includes/sesion.php";
exigir_bibliotecario();
require_once __DIR__ . "/config/conexion.php";

/** @var mysqli $conexion */
if (!isset($conexion) || !($conexion instanceof mysqli)) {
    die("No se pudo establecer la conexión con la base de datos.");
}

$pagina_activa = "datos_biblioteca.php";
$error = "";
$mensaje = $_SESSION["mensaje_general"] ?? "";
unset($_SESSION["mensaje_general"]);

if (empty($_SESSION["csrf_general"])) {
    $_SESSION["csrf_general"] = bin2hex(random_bytes(32));
}

$datos = [];
$carga = false;

function escapar_general($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function subir_general($campo) {
    if (!in_array($campo, ["logo", "imagen_portada"], true)) {
        throw new RuntimeException("Tipo de imagen no permitido.");
    }

    if (!isset($_FILES[$campo]) || !is_array($_FILES[$campo])) {
        throw new RuntimeException("No se recibió ningún archivo.");
    }

    $a = $_FILES[$campo];
    $max = ($campo === "logo" ? 2 : 5) * 1024 * 1024;

    if (($a["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $mensajes = [
            UPLOAD_ERR_INI_SIZE => "La imagen supera el tamaño máximo permitido por el servidor.",
            UPLOAD_ERR_FORM_SIZE => "La imagen supera el tamaño permitido por el formulario.",
            UPLOAD_ERR_PARTIAL => "La imagen se recibió incompleta. Intenta subirla nuevamente.",
            UPLOAD_ERR_NO_FILE => "Selecciona una imagen antes de continuar.",
            UPLOAD_ERR_NO_TMP_DIR => "El servidor no tiene disponible la carpeta temporal.",
            UPLOAD_ERR_CANT_WRITE => "El servidor no pudo escribir el archivo recibido.",
            UPLOAD_ERR_EXTENSION => "Una extensión de PHP detuvo la carga de la imagen."
        ];
        throw new RuntimeException($mensajes[$a["error"]] ?? "Ocurrió un error al recibir la imagen.");
    }

    $temporal = $a["tmp_name"] ?? "";
    $tamano = (int) ($a["size"] ?? 0);
    if ($tamano <= 0 || $tamano > $max || !is_uploaded_file($temporal)) {
        throw new RuntimeException("Selecciona una imagen válida dentro del tamaño permitido.");
    }

    if (!class_exists("finfo")) {
        throw new RuntimeException("El servidor no tiene habilitada la validación de imágenes.");
    }

    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($temporal);
    $extensiones = ["image/png" => "png", "image/jpeg" => "jpg"];
    $imagen = @getimagesize($temporal);
    if (!isset($extensiones[$tipo]) || $imagen === false) {
        throw new RuntimeException("Solo se permiten imágenes PNG y JPG válidas.");
    }

    $directorio = __DIR__ . DIRECTORY_SEPARATOR . "upload" . DIRECTORY_SEPARATOR . "biblioteca";
    if (!is_dir($directorio) && !mkdir($directorio, 0755, true) && !is_dir($directorio)) {
        throw new RuntimeException("No se pudo crear la carpeta upload/biblioteca. Verifica los permisos del servidor.");
    }
    if (!is_writable($directorio)) {
        throw new RuntimeException("La carpeta upload/biblioteca no tiene permisos de escritura.");
    }

    $nombre = $campo . "_" . bin2hex(random_bytes(16)) . "." . $extensiones[$tipo];
    $destino = $directorio . DIRECTORY_SEPARATOR . $nombre;
    if (!move_uploaded_file($temporal, $destino)) {
        throw new RuntimeException("No se pudo guardar la imagen en el servidor.");
    }

    // La ruta guardada en MySQL es relativa a la carpeta de este sitio web.
    return "upload/biblioteca/" . $nombre;
}

function url_imagen_general($ruta, $predeterminada) {
    $ruta = trim((string) $ruta);
    if ($ruta === "") {
        return $predeterminada;
    }

    $ruta = str_replace("\\", "/", $ruta);
    $ruta = ltrim($ruta, "/");
    // Evita que una ruta almacenada en la BD pueda salir de la carpeta del sitio.
    if (strpos($ruta, "../") !== false || strpos($ruta, "..\\") !== false) {
        return $predeterminada;
    }

    $archivo = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $ruta);
    $version = is_file($archivo) ? (string) filemtime($archivo) : (string) time();
    return "./" . $ruta . "?v=" . rawurlencode($version);
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $resultado = mysqli_query($conexion, "SELECT b.*, u.usuario FROM tblbiblioteca b LEFT JOIN tblbibliotecario u ON b.id_bibliotecario=u.id_bibliotecario ORDER BY b.id_biblioteca LIMIT 1");
    $datos = mysqli_fetch_assoc($resultado) ?: [];
    mysqli_free_result($resultado);

    if (!$datos) {
        throw new RuntimeException("No existe el registro de biblioteca.");
    }
    $carga = true;

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token = $_POST["csrf"] ?? "";
        $apartado = $_POST["apartado"] ?? "";
        $id = (int) $datos["id_biblioteca"];
        $usuario = (int) ($_SESSION["id_bibliotecario"] ?? 0);

        if (!is_string($token) || !hash_equals($_SESSION["csrf_general"], $token) || $usuario <= 0) {
            throw new RuntimeException("Formulario no válido.");
        }

        $gruposTexto = [
            "identidad" => [
                "campos" => ["nombre", "lema"],
                "columnas" => ["nombre_biblioteca", "lema"]
            ],
            "inicio" => [
                "campos" => ["texto_portada", "lema_cbta"],
                "columnas" => ["texto_portada", "lema_cbta"]
            ],
            "descripcion_cbta" => [
                "campos" => ["descripcion_cbta"],
                "columnas" => ["descripcion_cbta"]
            ],
            "descripcion_biblioteca" => [
                "campos" => ["descripcion_biblioteca"],
                "columnas" => ["descripcion"]
            ]
        ];

        if (isset($gruposTexto[$apartado])) {
            $campos = $gruposTexto[$apartado]["campos"];
            $columnas = $gruposTexto[$apartado]["columnas"];

            foreach ($columnas as $columna) {
                if (!array_key_exists($columna, $datos)) {
                    throw new RuntimeException("No existe la columna necesaria para guardar este submódulo: " . $columna);
                }
            }

            $sql = "UPDATE tblbiblioteca SET " . implode("=?, ", $columnas) . "=?, fecha_actualizada=NOW(), id_bibliotecario=? WHERE id_biblioteca=?";
        } elseif (in_array($apartado, ["mision", "vision"], true)) {
            $columna = $apartado;
            $campos = [$apartado];
            if (!array_key_exists($columna, $datos)) {
                throw new RuntimeException("No existe la columna necesaria para guardar este submódulo: " . $columna);
            }
            $sql = "UPDATE tblbiblioteca SET " . $columna . "=?, fecha_actualizada=NOW(), id_bibliotecario=? WHERE id_biblioteca=?";
        } elseif (in_array($apartado, ["logo", "imagen_portada"], true)) {
            if (!array_key_exists($apartado, $datos)) {
                throw new RuntimeException("Falta la columna de almacenamiento de la imagen.");
            }
            $ruta = subir_general($apartado);
            $consulta = null;
            try {
                $sqlImagen = "UPDATE tblbiblioteca SET " . $apartado . "=?, fecha_actualizada=NOW(), id_bibliotecario=? WHERE id_biblioteca=?";
                $consulta = mysqli_prepare($conexion, $sqlImagen);
                mysqli_stmt_bind_param($consulta, "sii", $ruta, $usuario, $id);
                mysqli_stmt_execute($consulta);

                if (mysqli_stmt_affected_rows($consulta) < 1) {
                    throw new RuntimeException("La imagen se recibió, pero no se confirmó la actualización del registro en la base de datos.");
                }
            } catch (Throwable $e) {
                $archivoNuevo = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $ruta);
                if (is_file($archivoNuevo)) {
                    @unlink($archivoNuevo);
                }
                throw $e;
            } finally {
                if ($consulta instanceof mysqli_stmt) {
                    mysqli_stmt_close($consulta);
                }
            }
            $_SESSION["mensaje_general"] = "La imagen se guardó correctamente.";
            header("Location: datos_biblioteca.php");
            exit;
        } else {
            throw new RuntimeException("Apartado no disponible.");
        }

        // Campos opcionales permitidos vacíos
        $opcionales = ["lema", "texto_portada", "lema_cbta", "descripcion_cbta"];
        $valores = [];
        foreach ($campos as $campo) {
            $v = $_POST[$campo] ?? null;
            if (!is_string($v)) {
                throw new RuntimeException("Datos no válidos.");
            }
            $limpio = trim($v);
            if (!in_array($campo, $opcionales, true) && $limpio === "") {
                throw new RuntimeException("Completa los campos obligatorios.");
            }
            $limiteMax = in_array($campo, ["nombre", "lema", "lema_cbta"], true) ? 255 : 3000;
            if (mb_strlen($limpio, "UTF-8") > $limiteMax) {
                throw new RuntimeException("Uno de los campos supera el límite de caracteres permitido.");
            }
            $valores[] = $limpio;
            // Mantener valor en pantalla si falla otro campo
            $colMapa = ($campo === "nombre") ? "nombre_biblioteca" : (($campo === "descripcion_biblioteca") ? "descripcion" : $campo);
            $datos[$colMapa] = $limpio;
        }

        $consulta = mysqli_prepare($conexion, $sql);
        $tipos = str_repeat("s", count($valores)) . "ii";
        $valores[] = $usuario;
        $valores[] = $id;
        mysqli_stmt_bind_param($consulta, $tipos, ...$valores);
        mysqli_stmt_execute($consulta);
        mysqli_stmt_close($consulta);

        $_SESSION["mensaje_general"] = "Los cambios se guardaron correctamente.";
        header("Location: datos_biblioteca.php");
        exit;
    }
} catch (Throwable $e) {
    error_log("General: " . $e->getMessage());
    $error = $e instanceof mysqli_sql_exception ? "No se pudo consultar o guardar la información." : $e->getMessage();
}
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Información general - Datos de la biblioteca</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />

        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/bibliotecario.css?v=<?= is_readable(__DIR__ . '/css/bibliotecario.css') ? filemtime(__DIR__ . '/css/bibliotecario.css') : '1' ?>" />
    <style>
        .submodulos-contenido {
            display: grid;
            gap: 12px;
            padding: 18px 22px 22px;
        }
        .submodulo-desplegable {
            border: 1px solid #dce5e1;
            border-radius: 12px;
            overflow: hidden;
            background: #fff;
        }
        .submodulo-encabezado {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 3px 14px;
            align-items: center;
            padding: 15px 18px;
            cursor: pointer;
            list-style: none;
        }
        .submodulo-encabezado::-webkit-details-marker { display: none; }
        .submodulo-titulo {
            color: #124f37;
            font-weight: 600;
        }
        .submodulo-descripcion {
            grid-column: 1;
            color: #64748b;
            font-size: .92rem;
        }
        .submodulo-flecha {
            grid-column: 2;
            grid-row: 1 / span 2;
            width: 18px;
            height: 18px;
            transition: transform .2s ease;
        }
        .submodulo-desplegable[open] > .submodulo-encabezado {
            background: #e6f4ed;
        }
        .submodulo-desplegable[open] .submodulo-flecha {
            transform: rotate(180deg);
        }
        .submodulo-formulario {
            padding: 18px;
            border-top: 1px solid #e5ece8;
        }
</style>
</head>

    <body>
        <!-- Iconos (set Lucide, trazo lineal) -->
        <svg xmlns="http://www.w3.org/2000/svg" style="display: none">
            <symbol id="i-clipboard-list" viewBox="0 0 24 24"><rect width="8" height="4" x="8" y="2" rx="1" ry="1" /><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" /><path d="M12 11h4" /><path d="M12 16h4" /><path d="M8 11h.01" /><path d="M8 16h.01" /></symbol>
            <symbol id="i-book-open" viewBox="0 0 24 24"><path d="M12 7v14" /><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" /></symbol>
            <symbol id="i-layout-dashboard" viewBox="0 0 24 24"><rect width="7" height="9" x="3" y="3" rx="1" /><rect width="7" height="5" x="14" y="3" rx="1" /><rect width="7" height="9" x="14" y="12" rx="1" /><rect width="7" height="5" x="3" y="16" rx="1" /></symbol>
            <symbol id="i-building" viewBox="0 0 24 24"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" /><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2" /><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2" /><path d="M10 6h4" /><path d="M10 10h4" /><path d="M10 14h4" /><path d="M10 18h4" /></symbol>
            <symbol id="i-lock" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2" ry="2" /><path d="M7 11V7a5 5 0 0 1 10 0v4" /></symbol>
            <symbol id="i-log-out" viewBox="0 0 24 24"><path d="m16 17 5-5-5-5" /><path d="M21 12H9" /><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" /></symbol>
            <symbol id="i-user" viewBox="0 0 24 24"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" /><circle cx="12" cy="7" r="4" /></symbol>
            <symbol id="i-target" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" /><circle cx="12" cy="12" r="6" /><circle cx="12" cy="12" r="2" /></symbol>
            <symbol id="i-image" viewBox="0 0 24 24"><rect width="18" height="18" x="3" y="3" rx="2" ry="2" /><circle cx="9" cy="9" r="2" /><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" /></symbol>
            <symbol id="i-upload" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" /><path d="m17 8-5-5-5 5" /><path d="M12 3v12" /></symbol>
            <symbol id="i-chevron-right" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6" /></symbol>
        </svg>

        <div class="admin-layout">
            <?php include __DIR__ . "/includes/sidebar_bibliotecario.php"; ?>

            <main class="admin-main">
                <div class="admin-content">
                    <nav class="breadcrumb-line" aria-label="Ruta de navegación">
                        <a href="datos_biblioteca.php">Datos de la biblioteca</a>
                        <svg class="icon"><use href="#i-chevron-right" /></svg>
                        <span>Información general</span>
                    </nav>
                    <h1 class="page-title">Información general</h1>
                    <p class="page-subtitle">
                        Edita la identidad de la biblioteca y los textos que se muestran en el inicio público y en la página Nosotros.
                    </p>

                    <?php if ($error !== ""): ?>
                        <div class="alert alert-danger" role="alert"><?= escapar_general($error) ?></div>
                    <?php endif; ?>
                    <?php if ($mensaje !== ""): ?>
                        <div class="alert alert-success" role="status"><?= escapar_general($mensaje) ?></div>
                    <?php endif; ?>

                    <div class="form-layout">
                        <!-- Columna izquierda -->
                        <div class="form-column">
                            <!-- Módulo desplegable: Identidad -->
                            <details class="form-card general-desplegable" <?= $error !== "" && in_array(($_POST["apartado"] ?? ""), ["identidad", "inicio", "descripcion_cbta", "descripcion_biblioteca"], true) ? "open" : "" ?>>
                                <summary class="general-encabezado">
                                    <div class="card-icon">
                                        <svg class="icon"><use href="#i-building" /></svg>
                                    </div>
                                    <div>
                                        <span class="card-title d-block">Identidad</span>
                                        <p class="card-subtitle">Nombre, lemas y textos del inicio y de la página Nosotros.</p>
                                    </div>
                                    <svg class="icon general-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                </summary>

                                <div class="submodulos-contenido">
                                    <details class="submodulo-desplegable" <?= $error !== "" && ($_POST["apartado"] ?? "") === "identidad" ? "open" : "" ?>>
                                        <summary class="submodulo-encabezado">
                                            <span class="submodulo-titulo">Identidad de la biblioteca</span>
                                            <span class="submodulo-descripcion">Nombre y lema institucional.</span>
                                            <svg class="icon submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                        </summary>
                                        <form method="POST" class="submodulo-formulario">
                                            <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                            <input type="hidden" name="apartado" value="identidad">
                                            <div class="field-block">
                                                <label for="nombre" class="field-label">Nombre de la biblioteca</label>
                                                <input type="text" id="nombre" name="nombre" class="form-control" maxlength="255" required value="<?= escapar_general($datos["nombre_biblioteca"] ?? "") ?>" />
                                            </div>
                                            <div class="field-block">
                                                <label for="lema" class="field-label">Lema de la biblioteca <span class="optional">(opcional)</span></label>
                                                <input type="text" id="lema" name="lema" class="form-control" maxlength="255" value="<?= escapar_general($datos["lema"] ?? "") ?>" />
                                            </div>
                                            <div class="actions-row mt-3">
                                                <button type="submit" class="btn btn-primary-brand" <?= !$carga ? "disabled" : "" ?>>Guardar cambios</button>
                                            </div>
                                        </form>
                                    </details>

                                    <details class="submodulo-desplegable" <?= $error !== "" && ($_POST["apartado"] ?? "") === "inicio" ? "open" : "" ?>>
                                        <summary class="submodulo-encabezado">
                                            <span class="submodulo-titulo">Contenido de la página de inicio</span>
                                            <span class="submodulo-descripcion">Texto de portada y lema del CBTa.</span>
                                            <svg class="icon submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                        </summary>
                                        <form method="POST" class="submodulo-formulario">
                                            <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                            <input type="hidden" name="apartado" value="inicio">
                                            <?php if (!array_key_exists("texto_portada", $datos) || !array_key_exists("lema_cbta", $datos)): ?>
                                                <p class="field-note mb-2">Faltan columnas de almacenamiento para uno o más campos de este submódulo.</p>
                                            <?php endif; ?>
                                            <div class="field-block">
                                                <label for="texto_portada" class="field-label">Texto de portada <span class="optional">(opcional)</span></label>
                                                <textarea id="texto_portada" name="texto_portada" <?= !array_key_exists("texto_portada", $datos) ? "disabled" : "" ?> class="form-control" rows="3" maxlength="3000"><?= escapar_general($datos["texto_portada"] ?? "") ?></textarea>
                                                <p class="field-note">Aparece debajo del título principal del inicio.</p>
                                            </div>
                                            <div class="field-block">
                                                <label for="lema_cbta" class="field-label">Lema del CBTa <span class="optional">(opcional)</span></label>
                                                <input type="text" id="lema_cbta" name="lema_cbta" <?= !array_key_exists("lema_cbta", $datos) ? "disabled" : "" ?> class="form-control" maxlength="255" value="<?= escapar_general($datos["lema_cbta"] ?? "") ?>" />
                                            </div>
                                            <div class="actions-row mt-3">
                                                <button type="submit" class="btn btn-primary-brand" <?= !$carga || !array_key_exists("texto_portada", $datos) || !array_key_exists("lema_cbta", $datos) ? "disabled" : "" ?>>Guardar cambios</button>
                                            </div>
                                        </form>
                                    </details>

                                    <details class="submodulo-desplegable" <?= $error !== "" && ($_POST["apartado"] ?? "") === "descripcion_cbta" ? "open" : "" ?>>
                                        <summary class="submodulo-encabezado">
                                            <span class="submodulo-titulo">Información del CBTa</span>
                                            <span class="submodulo-descripcion">Descripción que aparece en la página Nosotros.</span>
                                            <svg class="icon submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                        </summary>
                                        <form method="POST" class="submodulo-formulario">
                                            <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                            <input type="hidden" name="apartado" value="descripcion_cbta">
                                            <div class="field-block">
                                                <label for="descripcion_cbta" class="field-label">Descripción del CBTa <span class="optional">(opcional)</span></label>
                                                <textarea id="descripcion_cbta" name="descripcion_cbta" <?= !array_key_exists("descripcion_cbta", $datos) ? "disabled" : "" ?> class="form-control" rows="3" maxlength="3000"><?= escapar_general($datos["descripcion_cbta"] ?? "") ?></textarea>
                                                <p class="field-note">Se muestra en «Sobre el CBTa No. 5» de la página Nosotros.</p>
                                            </div>
                                            <div class="actions-row mt-3">
                                                <button type="submit" class="btn btn-primary-brand" <?= !$carga || !array_key_exists("descripcion_cbta", $datos) ? "disabled" : "" ?>>Guardar cambios</button>
                                            </div>
                                        </form>
                                    </details>

                                    <details class="submodulo-desplegable" <?= $error !== "" && ($_POST["apartado"] ?? "") === "descripcion_biblioteca" ? "open" : "" ?>>
                                        <summary class="submodulo-encabezado">
                                            <span class="submodulo-titulo">Información de la biblioteca</span>
                                            <span class="submodulo-descripcion">Descripción de los servicios y propósito de la biblioteca.</span>
                                            <svg class="icon submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                        </summary>
                                        <form method="POST" class="submodulo-formulario">
                                            <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                            <input type="hidden" name="apartado" value="descripcion_biblioteca">
                                            <div class="field-block">
                                                <label for="descripcion_biblioteca" class="field-label">Descripción de la biblioteca</label>
                                                <textarea id="descripcion_biblioteca" name="descripcion_biblioteca" class="form-control" rows="3" maxlength="3000" required><?= escapar_general($datos["descripcion"] ?? "") ?></textarea>
                                                <p class="field-note">Se muestra en «La biblioteca escolar» de la página Nosotros.</p>
                                            </div>
                                            <div class="actions-row mt-3">
                                                <button type="submit" class="btn btn-primary-brand" <?= !$carga ? "disabled" : "" ?>>Guardar cambios</button>
                                            </div>
                                        </form>
                                    </details>
                                </div>
                            </details>

                            <!-- Módulo desplegable: Misión y visión -->
                            <details class="form-card general-desplegable" <?= $error !== "" && in_array(($_POST["apartado"] ?? ""), ["mision", "vision"], true) ? "open" : "" ?>>
                                <summary class="general-encabezado">
                                    <div class="card-icon">
                                        <svg class="icon"><use href="#i-target" /></svg>
                                    </div>
                                    <div>
                                        <span class="card-title d-block">Misión y visión</span>
                                        <p class="card-subtitle">Se muestran en la página Nosotros.</p>
                                    </div>
                                    <svg class="icon general-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                </summary>

                                <div class="submodulos-contenido">
                                    <details class="submodulo-desplegable" <?= $error !== "" && ($_POST["apartado"] ?? "") === "mision" ? "open" : "" ?>>
                                        <summary class="submodulo-encabezado">
                                            <span class="submodulo-titulo">Misión</span>
                                            <span class="submodulo-descripcion">Propósito principal de la biblioteca.</span>
                                            <svg class="icon submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                        </summary>
                                        <form method="POST" class="submodulo-formulario">
                                            <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                            <input type="hidden" name="apartado" value="mision">
                                            <div class="field-block">
                                                <label for="mision" class="field-label">Misión</label>
                                                <textarea id="mision" name="mision" class="form-control" rows="3" maxlength="3000" required><?= escapar_general($datos["mision"] ?? "") ?></textarea>
                                            </div>
                                            <div class="actions-row mt-3">
                                                <button type="submit" class="btn btn-primary-brand" <?= !$carga ? "disabled" : "" ?>>Guardar cambios</button>
                                            </div>
                                        </form>
                                    </details>

                                    <details class="submodulo-desplegable" <?= $error !== "" && ($_POST["apartado"] ?? "") === "vision" ? "open" : "" ?>>
                                        <summary class="submodulo-encabezado">
                                            <span class="submodulo-titulo">Visión</span>
                                            <span class="submodulo-descripcion">Meta y proyección futura de la biblioteca.</span>
                                            <svg class="icon submodulo-flecha" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                        </summary>
                                        <form method="POST" class="submodulo-formulario">
                                            <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                            <input type="hidden" name="apartado" value="vision">
                                            <div class="field-block">
                                                <label for="vision" class="field-label">Visión</label>
                                                <textarea id="vision" name="vision" class="form-control" rows="3" maxlength="3000" required><?= escapar_general($datos["vision"] ?? "") ?></textarea>
                                            </div>
                                            <div class="actions-row mt-3">
                                                <button type="submit" class="btn btn-primary-brand" <?= !$carga ? "disabled" : "" ?>>Guardar cambios</button>
                                            </div>
                                        </form>
                                    </details>
                                </div>
                            </details>
                        </div>

                        <!-- Columna derecha -->
                        <div class="form-column">
                            <section class="form-card">
                                <div class="card-header-row has-subtitle">
                                    <div class="card-icon">
                                        <svg class="icon"><use href="#i-image" /></svg>
                                    </div>
                                    <div>
                                        <h2 class="card-title">Imágenes</h2>
                                        <p class="card-subtitle">Logo e imagen principal del inicio público.</p>
                                    </div>
                                </div>

                                <div class="upload-row stacked">
                                    <form class="upload-logo" method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                        <input type="hidden" name="apartado" value="logo">
                                        <span class="field-label">Logo</span>
                                        <div class="upload-preview on-white">
                                            <img src="<?= escapar_general(url_imagen_general($datos["logo"] ?? "", "./img/logo-cbta5.png")) ?>" alt="Logo actual" />
                                        </div>
                                        <input type="file" id="logo" name="logo" <?= !array_key_exists("logo", $datos) ? "disabled" : "" ?> class="upload-input" accept=".png,.jpg,.jpeg,image/png,image/jpeg" />
                                        <label for="logo" class="btn-upload">
                                            <svg class="icon"><use href="#i-upload" /></svg> Cambiar logo
                                        </label>
                                        <span class="file-name" data-for="logo"></span>
                                        <p class="field-note">PNG o JPG. Máx. 2 MB.</p>
                                    </form>

                                    <form class="upload-main" method="POST" enctype="multipart/form-data">
                                        <input type="hidden" name="csrf" value="<?= escapar_general($_SESSION["csrf_general"]) ?>">
                                        <input type="hidden" name="apartado" value="imagen_portada">
                                        <span class="field-label">Imagen principal (portada)</span>
                                        <div class="upload-preview cover">
                                            <img src="<?= escapar_general(url_imagen_general($datos["imagen_portada"] ?? "", "./img/biblioteca-hero.jpg")) ?>" alt="Imagen principal actual" />
                                        </div>
                                        <input type="file" id="imagen_portada" name="imagen_portada" <?= !array_key_exists("imagen_portada", $datos) ? "disabled" : "" ?> class="upload-input" accept=".jpg,.jpeg,.png,image/png,image/jpeg" />
                                        <label for="imagen_portada" class="btn-upload">
                                            <svg class="icon"><use href="#i-upload" /></svg> Cambiar imagen
                                        </label>
                                        <span class="file-name" data-for="imagen_portada"></span>
                                        <p class="field-note">
                                            Recomendada 1920 × 800 px · JPG o PNG · Máx. 5 MB. Se muestra de fondo en la portada.
                                        </p>
                                    </form>
                                </div>
                            </section>

                            <div class="update-box">
                                <p class="label">Última actualización</p>
                                <p class="value">
                                    <?= escapar_general(
                                        (!empty($datos["fecha_actualizada"]) ? date("d/m/Y, H:i", strtotime($datos["fecha_actualizada"])) : "Sin registro") .
                                        (!empty($datos["usuario"]) ? " · " . $datos["usuario"] : "")
                                    ) ?>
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
        <script>
            // Envío automático compatible al seleccionar imagen
            document.querySelectorAll(".upload-input").forEach(function (campo) {
                campo.addEventListener("change", function () {
                    var texto = document.querySelector('.file-name[data-for="' + campo.id + '"]');
                    if (campo.files && campo.files.length > 0) {
                        if (texto) texto.textContent = "Subiendo " + campo.files[0].name + "...";
                        campo.form.submit();
                    }
                });
            });

            // Los módulos principales conservan su comportamiento independiente.
            // Los submódulos internos se despliegan sin cerrar el módulo padre.
            document.querySelectorAll(".general-desplegable").forEach(function (det) {
                det.addEventListener("toggle", function () {
                    if (!det.open) {
                        det.querySelectorAll("details[open]").forEach(function (hijo) {
                            hijo.open = false;
                        });
                    }
                });
            });
        </script>
    </body>
</html>