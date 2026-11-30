<?php
require "includes/sesion.php";
exigir_bibliotecario();
require "config/conexion.php";
$pagina_activa = "datos_biblioteca.php";
$error = "";
$mensaje = $_SESSION["mensaje_general"] ?? ""; unset($_SESSION["mensaje_general"]);
if (empty($_SESSION["csrf_general"])) $_SESSION["csrf_general"] = bin2hex(random_bytes(32));
$datos = []; $carga = false;
function escapar_general($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); }
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $resultado = mysqli_query($conexion,"SELECT b.*, u.usuario FROM tblbiblioteca b LEFT JOIN tblbibliotecario u ON b.id_bibliotecario=u.id_bibliotecario ORDER BY b.id_biblioteca LIMIT 1");
    $datos = mysqli_fetch_assoc($resultado) ?: []; mysqli_free_result($resultado);
    if (!$datos) throw new RuntimeException("No existe el registro de biblioteca.");
    $carga = true;
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token = $_POST["csrf"] ?? ""; $apartado = $_POST["apartado"] ?? "";
        $id = (int)$datos["id_biblioteca"]; $usuario = (int)($_SESSION["id_bibliotecario"] ?? 0);
        if (!is_string($token) || !hash_equals($_SESSION["csrf_general"],$token) || $usuario <= 0) throw new RuntimeException("Formulario no válido.");
        if ($apartado === "identidad") {
            $campos = ["nombre","lema","descripcion_biblioteca"];
            $sql = "UPDATE tblbiblioteca SET nombre_biblioteca=?, lema=?, descripcion=?, fecha_actualizada=NOW(), id_bibliotecario=? WHERE id_biblioteca=?";
        } elseif ($apartado === "mision") {
            $campos = ["mision","vision"];
            $sql = "UPDATE tblbiblioteca SET mision=?, vision=?, fecha_actualizada=NOW(), id_bibliotecario=? WHERE id_biblioteca=?";
        } else throw new RuntimeException("Apartado no disponible.");
        $valores = [];
        foreach ($campos as $campo) {
            $v = $_POST[$campo] ?? null;
            if (!is_string($v) || trim($v)==="" || mb_strlen(trim($v),"UTF-8")>($campo==="nombre" || $campo==="lema" ? 255 : 3000)) throw new RuntimeException("Completa los campos dentro de los límites permitidos.");
            $valores[] = trim($v);
        }
        $consulta = mysqli_prepare($conexion,$sql);
        if ($apartado === "identidad") mysqli_stmt_bind_param($consulta,"sssii",$valores[0],$valores[1],$valores[2],$usuario,$id);
        else mysqli_stmt_bind_param($consulta,"ssii",$valores[0],$valores[1],$usuario,$id);
        mysqli_stmt_execute($consulta); mysqli_stmt_close($consulta);
        $_SESSION["mensaje_general"] = "Los cambios se guardaron correctamente.";
        header("Location: datos_biblioteca.php"); exit;
    }
} catch (Exception $e) { error_log($e->getMessage()); $error = $e instanceof mysqli_sql_exception ? "No se pudo consultar o guardar la información." : $e->getMessage(); }
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />

        <title>Información general - Datos de la biblioteca</title>

        <!-- Fuente Poppins (guia de estilos) -->
        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />

        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/bibliotecario.css" />
        <link rel="stylesheet" href="./css/datos_biblioteca.css" />
<link rel="stylesheet" href="./css/biblioteca_general.css" />

        
        
    </head>

    <body>
        <!-- Iconos (set Lucide, trazo lineal) -->
        <svg xmlns="http://www.w3.org/2000/svg" style="display: none">
            <symbol id="i-clipboard-list" viewBox="0 0 24 24">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" />
                <path d="M12 16h4" />
                <path d="M8 11h.01" />
                <path d="M8 16h.01" />
            </symbol>
            <symbol id="i-book-open" viewBox="0 0 24 24">
                <path d="M12 7v14" />
                <path
                    d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"
                />
            </symbol>
            <symbol id="i-layout-dashboard" viewBox="0 0 24 24">
                <rect width="7" height="9" x="3" y="3" rx="1" />
                <rect width="7" height="5" x="14" y="3" rx="1" />
                <rect width="7" height="9" x="14" y="12" rx="1" />
                <rect width="7" height="5" x="3" y="16" rx="1" />
            </symbol>
            <symbol id="i-building" viewBox="0 0 24 24">
                <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" />
                <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2" />
                <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2" />
                <path d="M10 6h4" />
                <path d="M10 10h4" />
                <path d="M10 14h4" />
                <path d="M10 18h4" />
            </symbol>
            <symbol id="i-lock" viewBox="0 0 24 24">
                <rect width="18" height="11" x="3" y="11" rx="2" ry="2" />
                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
            </symbol>
            <symbol id="i-log-out" viewBox="0 0 24 24">
                <path d="m16 17 5-5-5-5" />
                <path d="M21 12H9" />
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
            </symbol>
            <symbol id="i-user" viewBox="0 0 24 24">
                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
            </symbol>
            <symbol id="i-target" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" />
                <circle cx="12" cy="12" r="6" />
                <circle cx="12" cy="12" r="2" />
            </symbol>
            <symbol id="i-map-pin" viewBox="0 0 24 24">
                <path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0" />
                <circle cx="12" cy="10" r="3" />
            </symbol>
            <symbol id="i-clock" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" />
                <polyline points="12 6 12 12 16 14" />
            </symbol>
            <symbol id="i-calendar" viewBox="0 0 24 24">
                <path d="M8 2v4" />
                <path d="M16 2v4" />
                <rect width="18" height="18" x="3" y="4" rx="2" />
                <path d="M3 10h18" />
                <path d="m9 16 2 2 4-4" />
            </symbol>
            <symbol id="i-info" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" />
                <path d="M12 16v-4" />
                <path d="M12 8h.01" />
            </symbol>
            <symbol id="i-circle-check" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" />
                <path d="m9 12 2 2 4-4" />
            </symbol>
            <symbol id="i-image" viewBox="0 0 24 24">
                <rect width="18" height="18" x="3" y="3" rx="2" ry="2" />
                <circle cx="9" cy="9" r="2" />
                <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" />
            </symbol>
            <symbol id="i-upload" viewBox="0 0 24 24">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                <path d="m17 8-5-5-5 5" />
                <path d="M12 3v12" />
            </symbol>
            <symbol id="i-trash" viewBox="0 0 24 24">
                <path d="M3 6h18" />
                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6" />
                <path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
                <path d="M10 11v6" />
                <path d="M14 11v6" />
            </symbol>
            <symbol id="i-plus" viewBox="0 0 24 24">
                <path d="M5 12h14" />
                <path d="M12 5v14" />
            </symbol>
            <symbol id="i-bell" viewBox="0 0 24 24">
                <path d="M3 20a1 1 0 0 1-1-1v-1a1 1 0 0 1 1-1h18a1 1 0 0 1 1 1v1a1 1 0 0 1-1 1Z" />
                <path d="M20 16a8 8 0 1 0-16 0" />
                <path d="M12 4v4" />
                <path d="M10 4h4" />
            </symbol>
            <symbol id="i-list-ordered" viewBox="0 0 24 24">
                <path d="M10 12h11" />
                <path d="M10 18h11" />
                <path d="M10 6h11" />
                <path d="M4 10h2" />
                <path d="M4 6h1v4" />
                <path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1" />
            </symbol>
            <symbol id="i-list-checks" viewBox="0 0 24 24">
                <path d="m3 17 2 2 4-4" />
                <path d="m3 7 2 2 4-4" />
                <path d="M13 6h8" />
                <path d="M13 12h8" />
                <path d="M13 18h8" />
            </symbol>
            <symbol id="i-circle-help" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" />
                <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3" />
                <path d="M12 17h.01" />
            </symbol>
            <symbol id="i-shield-check" viewBox="0 0 24 24">
                <path
                    d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"
                />
                <path d="m9 12 2 2 4-4" />
            </symbol>
            <symbol id="i-triangle-alert" viewBox="0 0 24 24">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                <path d="M12 9v4" />
                <path d="M12 17h.01" />
            </symbol>
            <symbol id="i-chevron-down" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6" /></symbol>
            <symbol id="i-chevron-right" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6" /></symbol>
            <symbol id="i-school" viewBox="0 0 24 24">
                <path d="M14 22v-4a2 2 0 1 0-4 0v4" />
                <path d="m18 10 3.447 1.724a1 1 0 0 1 .553.894V20a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-7.382a1 1 0 0 1 .553-.894L6 10" />
                <path d="M18 5v17" />
                <path d="m4 6 7.106-3.553a2 2 0 0 1 1.788 0L20 6" />
                <path d="M6 5v17" />
                <circle cx="12" cy="9" r="2" />
            </symbol>
        </svg>

        <div class="admin-layout">
            <!-- Menu lateral del bibliotecario -->
            <?php include "includes/sidebar_bibliotecario.php"; ?>

            <!-- Contenido -->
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

                    <!-- Mensajes -->
<?php if ($error): ?><div class="alert alert-danger"><?= escapar_general($error) ?></div><?php endif; ?>
<?php if ($mensaje): ?><div class="alert alert-success"><?= escapar_general($mensaje) ?></div><?php endif; ?>

                    <div class="form-layout">
                            <!-- Columna izquierda -->
                            <div class="form-column">
                                <details class="form-card general-desplegable" name="apartados-general" <?= $error !== "" && ($_POST["apartado"] ?? "") === "identidad" ? "open" : "" ?>>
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
                                    <form method="POST" ><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION["csrf_general"], ENT_QUOTES, "UTF-8") ?>"><input type="hidden" name="apartado" value="identidad">
                                    <p class="field-note">Los campos deshabilitados requieren confirmar sus claves de almacenamiento.</p>
<div class="field-block">
                                        <label for="nombre" class="field-label">Nombre de la biblioteca</label>
                                        <input
                                            type="text"
                                            id="nombre"
                                            name="nombre"
                                            class="form-control"
                                            required
                                            value="<?= escapar_general($datos["nombre_biblioteca"] ?? "") ?>"
                                        />
                                    </div>

                                    <div class="field-block">
                                        <label for="lema" class="field-label">Lema de la biblioteca</label>
                                        <input type="text" id="lema" name="lema" class="form-control" value="<?= escapar_general($datos["lema"] ?? "") ?>" />
                                    </div>

                                    <div class="field-block">
                                        <label for="texto_portada" class="field-label">Texto de portada</label>
                                        <textarea id="texto_portada" name="texto_portada" disabled class="form-control" rows="3">
</textarea
                                        >
                                        <p class="field-note">Aparece debajo del título principal del inicio.</p>
                                    </div>

                                    <div class="field-block">
                                        <label for="lema_cbta" class="field-label">Lema del CBTa</label>
                                        <input type="text" id="lema_cbta" name="lema_cbta" disabled class="form-control" value="" />
                                    </div>

                                    <div class="field-block">
                                        <label for="descripcion" class="field-label">Descripción del CBTa</label>
                                        <textarea id="descripcion" name="descripcion" disabled class="form-control" rows="3">
</textarea
                                        >
                                        <p class="field-note">Se muestra en «Sobre el CBTa No. 5» de la página Nosotros.</p>
                                    </div>

                                    <div class="field-block">
                                        <label for="descripcion_biblioteca" class="field-label">Descripción de la biblioteca</label>
                                        <textarea id="descripcion_biblioteca" name="descripcion_biblioteca" class="form-control" rows="3">
<?= escapar_general($datos["descripcion"] ?? "") ?></textarea
                                        >
                                        <p class="field-note">Se muestra en «La biblioteca escolar» de la página Nosotros.</p>
                                    </div>
                                <div class="actions-row mt-3"><button type="submit" class="btn btn-primary-brand" <?= !$carga ? "disabled" : "" ?>>Guardar cambios</button></div></form>
                                </details>

                                <details class="form-card general-desplegable" name="apartados-general" <?= $error !== "" && ($_POST["apartado"] ?? "") === "mision" ? "open" : "" ?>>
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
                                    <form method="POST" ><input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION["csrf_general"], ENT_QUOTES, "UTF-8") ?>"><input type="hidden" name="apartado" value="mision">
                                    <div class="field-block">
                                        <label for="mision" class="field-label">Misión</label>
                                        <textarea id="mision" name="mision" class="form-control" rows="3"><?= escapar_general($datos["mision"] ?? "") ?></textarea>
                                    </div>

                                    <div class="field-block">
                                        <label for="vision" class="field-label">Visión</label>
                                        <textarea id="vision" name="vision" class="form-control" rows="3"><?= escapar_general($datos["vision"] ?? "") ?></textarea>
                                    </div>
                                <div class="actions-row mt-3"><button type="submit" class="btn btn-primary-brand" <?= !$carga ? "disabled" : "" ?>>Guardar cambios</button></div></form>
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
                                            <h2 class="card-title">Imágenes</h2><p class="field-note">Actualización pendiente de confirmar el almacenamiento de imágenes.</p>
                                            <p class="card-subtitle">Logo e imagen principal del inicio público.</p>
                                        </div>
                                    </div>

                                    <div class="upload-row stacked">
                                        <div class="upload-logo">
                                            <span class="field-label">Logo</span>
                                            <div class="upload-preview on-white">
                                                <img src="./img/logo-cbta5.png" alt="Logo actual" />
                                            </div>
                                            <input type="file" id="logo" name="logo" disabled class="upload-input" accept=".png,.svg,.jpg,.jpeg" />
                                            <label for="logo" class="btn-upload"
                                                ><svg class="icon"><use href="#i-upload" /></svg> Cambiar logo</label
                                            >
                                            <span class="file-name" data-for="logo"></span>
                                            <p class="field-note">PNG o SVG con fondo transparente. Máx. 2 MB.</p>
                                        </div>

                                        <div class="upload-main">
                                            <span class="field-label">Imagen principal (portada)</span>
                                            <div class="upload-preview cover">
                                                <img src="./img/biblioteca-hero.jpg" alt="Imagen principal actual" />
                                            </div>
                                            <input
                                                type="file"
                                                id="imagen_portada"
                                                name="imagen_portada" disabled
                                                class="upload-input"
                                                accept=".jpg,.jpeg,.png,.webp"
                                            />
                                            <label for="imagen_portada" class="btn-upload"
                                                ><svg class="icon"><use href="#i-upload" /></svg> Cambiar imagen</label
                                            >
                                            <span class="file-name" data-for="imagen_portada"></span>
                                            <p class="field-note">
                                                Recomendada 1920 × 800 px · JPG o PNG · Máx. 5 MB. Se muestra de fondo en la portada.
                                            </p>
                                        </div>
                                    </div>
                                </section>

                                <!-- Ultima actualizacion -->
                                <div class="update-box">
                                    <p class="label">Última actualización</p>
                                    <p class="value"><?= escapar_general(($datos["fecha_actualizada"] ?? "Sin registro") . (!empty($datos["usuario"]) ? " · " . $datos["usuario"] : "")) ?></p>
                                    <p class="note">La fecha, la hora y el usuario lo registra el sistema al guardar.</p>
                                </div>
                            </div>
                        </div>

                        
                </div>
            </main>
        </div>

        <?php include "includes/iconos.php"; ?>
        <?php include "includes/iconos_catalogo.php"; ?>

        <script src="./js/bootstrap.bundle.min.js"></script>
        <script src="./js/ver_password.js"></script>
        <script>
            // muestra el nombre del archivo elegido en logo e imagen principal
            document.querySelectorAll(".upload-input").forEach(function (campo) {
                campo.addEventListener("change", function () {
                    var texto = document.querySelector('.file-name[data-for="' + campo.id + '"]');
                    texto.textContent = campo.files.length ? campo.files[0].name : "";
                });
            });
        </script>
    </body>
</html>
