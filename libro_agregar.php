<?php
session_start();

// Candado de seguridad: verifica que exista sesión de bibliotecario activa
if (!isset($_SESSION['id_bibliotecario'])) {
    header('Location: login.php?error=acceso_denegado');
    exit;
}

require_once __DIR__ . '/config/conexion.php';
$pagina_activa = "libro_agregar.php";
$error         = '';
$errorIsbn     = '';

// Limpia guiones, espacios y prefijo ISBN para comparar códigos con o sin guiones
function limpiarIsbnComparacion($codigo)
{
    $limpio = strtoupper(trim($codigo));
    $limpio = preg_replace('/^ISBN(?:-1[03])?:?\s*/', '', $limpio);
    return str_replace(['-', ' '], '', $limpio);
}

// Valida que el ISBN tenga 13 dígitos (iniciando con 978 o 979) o 10 dígitos, con o sin guiones
function obtenerErrorFormatoIsbn($codigo)
{
    $texto = strtoupper(trim($codigo));
    if ($texto === '') {
        return 'Ingresa el código ISBN del libro.';
    }

    $sinPrefijo = preg_replace('/^ISBN(?:-1[03])?:?\s*/', '', $texto);
    if (strpos($sinPrefijo, '--') !== false || !preg_match('/^[0-9][0-9\- ]*[0-9X]$/', $sinPrefijo)) {
        return 'Usa solo números y guiones (ej. 9786071234567 o 978-607-12-3456-7).';
    }

    $limpio   = str_replace(['-', ' '], '', $sinPrefijo);
    $longitud = strlen($limpio);

    if ($longitud === 13) {
        if (!preg_match('/^[0-9]{13}$/', $limpio)) {
            return 'La letra X al final solo es válida en códigos ISBN de 10 dígitos.';
        }
        $prefijo = substr($limpio, 0, 3);
        if ($prefijo !== '978' && $prefijo !== '979') {
            return 'El ISBN de 13 dígitos debe iniciar con 978 o 979.';
        }
        return '';
    }

    if ($longitud === 10) {
        if (!preg_match('/^[0-9]{9}[0-9X]$/', $limpio)) {
            return 'En un ISBN de 10 caracteres, los primeros 9 deben ser números.';
        }
        return '';
    }

    return 'Escribiste ' . $longitud . ' dígitos; el ISBN debe tener 13 dígitos (iniciando con 978/979) o 10 dígitos.';
}

// Verifica en vivo por AJAX si el ISBN escrito ya pertenece a otro libro registrado
if (isset($_GET['ajax_isbn']) && $_GET['ajax_isbn'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    $isbnConsulta = limpiarIsbnComparacion($_GET['isbn'] ?? '');
    $respuesta    = ['duplicado' => false, 'mensaje' => ''];

    if ($isbnConsulta !== '') {
        $sqlVerif  = "SELECT id_libro, titulo_libro FROM tbllibros
                      WHERE REPLACE(REPLACE(UPPER(ISBN), '-', ''), ' ', '') = ?
                      LIMIT 1";
        $stmtVerif = mysqli_prepare($conexion, $sqlVerif);
        if ($stmtVerif) {
            mysqli_stmt_bind_param($stmtVerif, "s", $isbnConsulta);
            mysqli_stmt_execute($stmtVerif);
            $resVerif = mysqli_stmt_get_result($stmtVerif);
            if ($libroExistente = mysqli_fetch_assoc($resVerif)) {
                $respuesta['duplicado'] = true;
                $respuesta['mensaje']   = 'Este ISBN ya pertenece al libro «' . $libroExistente['titulo_libro'] . '» (ID #' . $libroExistente['id_libro'] . '). Si llegaron más copias, agrégalas en Editar > Ejemplares físicos.';
            }
            mysqli_stmt_close($stmtVerif);
        }
    }
    echo json_encode($respuesta);
    exit;
}

// Procesa el formulario cuando se envía mediante el método POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo           = trim($_POST['titulo_libro'] ?? '');
    $isbn             = trim($_POST['isbn'] ?? '');
    $paginas          = trim($_POST['paginas'] ?? '');
    $idCategoria      = (int)($_POST['id_categoria'] ?? 0);
    $idEditorial      = (int)($_POST['id_editorial'] ?? 0);
    $idIdioma         = (int)($_POST['id_idioma'] ?? 0);
    $ejemplares       = trim($_POST['ejemplares'] ?? '1');
    $sinopsis         = trim($_POST['sinopsis'] ?? '');
    $publicado        = isset($_POST['publicado']) ? 1 : 0;
    $portada          = $_FILES['portada'] ?? null;
    $autoresRecibidos = $_POST['autores'] ?? [];

    // Filtra autores válidos sin duplicados para soportar libros con uno o varios autores
    $autoresLimpios = [];
    if (is_array($autoresRecibidos)) {
        foreach ($autoresRecibidos as $idAut) {
            $idAutInt = (int)$idAut;
            if ($idAutInt > 0 && !in_array($idAutInt, $autoresLimpios)) {
                $autoresLimpios[] = $idAutInt;
            }
        }
    }

    $mensajeFormatoIsbn = obtenerErrorFormatoIsbn($isbn);

    // Valida en el servidor campos obligatorios, formato ISBN-10/13 y que el ISBN no esté duplicado
    if (empty($titulo) || empty($isbn) || $idCategoria <= 0 || $idEditorial <= 0 || $idIdioma <= 0 || count($autoresLimpios) === 0) {
        $error = 'Completa todos los campos obligatorios marcados con asterisco (*).';
    } elseif ($mensajeFormatoIsbn !== '') {
        $errorIsbn = $mensajeFormatoIsbn;
        $error     = $mensajeFormatoIsbn;
    } elseif ($paginas !== '' && (!is_numeric($paginas) || (int)$paginas <= 0)) {
        $error = 'El número de páginas debe ser mayor a 0.';
    } elseif (!is_numeric($ejemplares) || (int)$ejemplares < 0) {
        $error = 'La cantidad de ejemplares iniciales debe ser un número mayor o igual a 0.';
    } else {
        $isbnComparar = limpiarIsbnComparacion($isbn);
        $sqlIsbn      = "SELECT id_libro, titulo_libro FROM tbllibros
                         WHERE REPLACE(REPLACE(UPPER(ISBN), '-', ''), ' ', '') = ?
                         LIMIT 1";
        $stmtIsbn = mysqli_prepare($conexion, $sqlIsbn);
        mysqli_stmt_bind_param($stmtIsbn, "s", $isbnComparar);
        mysqli_stmt_execute($stmtIsbn);
        $resIsbn = mysqli_stmt_get_result($stmtIsbn);
        if ($dup = mysqli_fetch_assoc($resIsbn)) {
            $errorIsbn = 'Este ISBN ya pertenece al libro «' . $dup['titulo_libro'] . '» (ID #' . $dup['id_libro'] . '). Si llegaron más copias, agrégalas en Editar > Ejemplares físicos.';
            $error     = $errorIsbn;
        }
        mysqli_stmt_close($stmtIsbn);
    }

    // Valida formato y peso de la portada antes de insertar el libro en la base de datos
    $subioPortada = false;
    $ext          = '';
    if (empty($error) && $portada && $portada['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($portada['error'] !== UPLOAD_ERR_OK) {
            $error = 'Ocurrió un error al subir la portada.';
        } else {
            $maxSize = 2 * 1024 * 1024;
            if ($portada['size'] > $maxSize) {
                $error = 'La portada supera el peso máximo de 2MB.';
            }

            $extPermitidas  = ['jpg', 'jpeg', 'png', 'webp'];
            $mimePermitidos = ['image/jpeg', 'image/png', 'image/webp'];
            $ext            = strtolower(pathinfo($portada['name'], PATHINFO_EXTENSION));

            $finfo    = finfo_open(FILEINFO_MIME_TYPE);
            $mimeReal = finfo_file($finfo, $portada['tmp_name']);
            finfo_close($finfo);

            if (!in_array($ext, $extPermitidas) || !in_array($mimeReal, $mimePermitidos)) {
                $error = 'Formato no válido. Solo se admiten imágenes JPG, PNG y WEBP.';
            }

            if (empty($error)) {
                $subioPortada = true;
            }
        }
    }

    // Inserta el libro primero para obtener su ID y guardar sus autores, portada y ejemplares
    if (empty($error)) {
        $paginasInt = ($paginas !== '') ? (int)$paginas : null;

        $sqlLibro  = "INSERT INTO tbllibros (id_editorial, id_categoria, id_idioma, titulo_libro, paginas, ISBN, estado) VALUES (?, ?, ?, ?, ?, ?, 'Activo')";
        $stmtLibro = mysqli_prepare($conexion, $sqlLibro);

        if ($stmtLibro) {
            mysqli_stmt_bind_param($stmtLibro, "iiisis", $idEditorial, $idCategoria, $idIdioma, $titulo, $paginasInt, $isbn);
            if (mysqli_stmt_execute($stmtLibro)) {
                $nuevoIdLibro = mysqli_insert_id($conexion);
                mysqli_stmt_close($stmtLibro);

                $nombrePortada = null;
                if ($subioPortada) {
                    if (!file_exists($dirPortadas)) {
                        mkdir($dirPortadas, 0777, true);
                    }
                    $nombreCandidato = 'libro' . $nuevoIdLibro . '.' . $ext;
                    if (move_uploaded_file($portada['tmp_name'], $dirPortadas . $nombreCandidato)) {
                        $nombrePortada = $nombreCandidato;
                    }
                }

                $sqlAutor  = "INSERT INTO tbllibro_autor (id_libro, id_autor) VALUES (?, ?)";
                $stmtAutor = mysqli_prepare($conexion, $sqlAutor);
                foreach ($autoresLimpios as $idAutorGuardar) {
                    mysqli_stmt_bind_param($stmtAutor, "ii", $nuevoIdLibro, $idAutorGuardar);
                    mysqli_stmt_execute($stmtAutor);
                }
                mysqli_stmt_close($stmtAutor);

                $sqlPub  = "INSERT INTO tblpublicacion_catalogo (id_libro, portada, sinopsis, publicado, fecha_publicacion) VALUES (?, ?, ?, ?, NOW())";
                $stmtPub = mysqli_prepare($conexion, $sqlPub);
                mysqli_stmt_bind_param($stmtPub, "issi", $nuevoIdLibro, $nombrePortada, $sinopsis, $publicado);
                mysqli_stmt_execute($stmtPub);
                mysqli_stmt_close($stmtPub);

                $cantEjemplares = (int)$ejemplares;
                if ($cantEjemplares > 0) {
                    $sqlEj  = "INSERT INTO tblejemplares (id_libro, inventario, fecha_adquisicion, estado) VALUES (?, ?, CURDATE(), 'Activo')";
                    $stmtEj = mysqli_prepare($conexion, $sqlEj);
                    for ($numInv = 1; $numInv <= $cantEjemplares; $numInv++) {
                        mysqli_stmt_bind_param($stmtEj, "ii", $nuevoIdLibro, $numInv);
                        mysqli_stmt_execute($stmtEj);
                    }
                    mysqli_stmt_close($stmtEj);
                }

                header('Location: inventario_libros.php?categoria=' . $idCategoria . '&guardado=1');
                exit;
            } else {
                $error = 'Error al registrar el libro: ' . mysqli_error($conexion);
            }
        }
    }
}

// Consulta catálogos de categorías, editoriales, idiomas y autores para los select del formulario
$resCategorias  = mysqli_query($conexion, "SELECT id_categoria, nombre FROM tblcategorias ORDER BY nombre ASC");
$resEditoriales = mysqli_query($conexion, "SELECT id_editorial, nombre_editorial FROM tbleditoriales ORDER BY nombre_editorial ASC");
$resIdiomas     = mysqli_query($conexion, "SELECT id_idioma, nombre_idioma FROM tblidiomas ORDER BY nombre_idioma ASC");
$resAutores     = mysqli_query($conexion, "SELECT id_autor, CONCAT_WS(' ', nombre, apellido_paterno, apellido_materno) AS nombre_completo FROM tblautores ORDER BY nombre ASC");

$listaAutores = [];
if ($resAutores) {
    while ($filaAut = mysqli_fetch_assoc($resAutores)) {
        $listaAutores[] = $filaAut;
    }
}

$autoresSeleccionados = [0];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['autores']) && is_array($_POST['autores'])) {
    $autoresSeleccionados = array_map('intval', $_POST['autores']);
}
$verCssBiblio = file_exists(__DIR__ . '/css/bibliotecario.css') ? filemtime(__DIR__ . '/css/bibliotecario.css') : '5';
$verJsLibro   = file_exists(__DIR__ . '/js/validar_libro.js') ? filemtime(__DIR__ . '/js/validar_libro.js') : '4';
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Alta de libro - Biblioteca Escolar CBTa No. 5</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />
        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/estilos.css" />
        <link rel="stylesheet" href="./css/bibliotecario.css?v=<?= $verCssBiblio ?>" />
    </head>

    <body>
        <?php include "includes/iconos.php"; ?>
        <?php include "includes/iconos_catalogo.php"; ?>

        <div class="admin-layout">
            <?php include "includes/sidebar_bibliotecario.php"; ?>

            <main class="admin-main">
                <div class="admin-content">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                        <div>
                            <h1 class="page-title">Alta de libro</h1>
                            <p class="page-subtitle mb-0">Completa cada apartado usando el submenú izquierdo o los botones de avance.</p>
                        </div>
                        <a href="inventario_libros.php" class="btn btn-outline-brand">
                            <svg class="icon"><use href="#i-arrow-left" /></svg> Ir al inventario
                        </a>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 mb-4"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <form id="formLibro" method="POST" action="" enctype="multipart/form-data" novalidate class="form-libro-spacious" data-url-isbn="libro_agregar.php">
                        <section id="sec-identificacion" class="panel p-4 p-lg-5 seccion-libro">
                            <div class="mb-4">
                                <h2 class="h5 fw-semibold section-green-title mb-1">1. Identificación y autores</h2>
                                <p class="small text-secondary mb-0">Ingresa el título oficial, verifica que el ISBN sea único y asigna uno o más autores.</p>
                            </div>

                            <div class="row g-4 mb-4">
                                <div class="col-lg-7">
                                    <label for="titulo_libro" class="form-label fw-medium">Título del libro *</label>
                                    <input type="text" name="titulo_libro" id="titulo_libro" class="form-control" placeholder="Ej. Introducción a los Algoritmos" value="<?= htmlspecialchars($_POST['titulo_libro'] ?? '') ?>" />
                                    <div id="feedback-titulo" class="invalid-feedback"></div>
                                </div>

                                <div class="col-lg-5">
                                    <label for="isbn" class="form-label fw-medium">Código ISBN *</label>
                                    <input
                                        type="text"
                                        name="isbn"
                                        id="isbn"
                                        class="form-control <?= $errorIsbn !== '' ? 'is-invalid' : '' ?>"
                                        placeholder="Ej. 9786071234567 o 978-607-12-3456-7"
                                        value="<?= htmlspecialchars($_POST['isbn'] ?? '') ?>"
                                        required
                                    />
                                    <div id="feedback-isbn" class="invalid-feedback"><?= htmlspecialchars($errorIsbn) ?></div>
                                    <div class="form-text">Acepta 13 dígitos (iniciando con 978 o 979) o 10 dígitos, con o sin guiones.</div>
                                </div>
                            </div>

                            <div>
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <label class="form-label fw-medium mb-0">Autor(es) del libro *</label>
                                    <a href="autores.php" class="link-add-catalog">+ Registrar nuevo autor</a>
                                </div>

                                <div id="contenedor-autores">
                                    <?php foreach ($autoresSeleccionados as $indice => $autorElegido): ?>
                                        <div class="fila-autor d-flex gap-2 <?= $indice > 0 ? 'mt-2' : '' ?>">
                                            <select name="autores[]" class="form-select select-autor">
                                                <option value="0">Selecciona un autor</option>
                                                <?php foreach ($listaAutores as $aut): ?>
                                                    <option value="<?= $aut['id_autor'] ?>" <?= $autorElegido === (int)$aut['id_autor'] ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($aut['nombre_completo']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if ($indice > 0): ?>
                                                <button type="button" class="btn btn-danger-soft btn-quitar-autor">Quitar</button>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div id="feedback-autor" class="invalid-feedback d-block"></div>

                                <button type="button" id="btnAgregarAutor" class="btn btn-outline-brand btn-sm mt-2">
                                    <svg class="icon"><use href="#i-plus" /></svg> Añadir otro autor al libro
                                </button>
                            </div>

                            <div class="d-flex justify-content-end pt-4 mt-4 border-top">
                                <button type="button" class="btn btn-brand btn-ir-seccion" data-destino="sec-clasificacion">
                                    Siguiente: Clasificación <svg class="icon"><use href="#i-arrow-right" /></svg>
                                </button>
                            </div>
                        </section>

                        <section id="sec-clasificacion" class="panel p-4 p-lg-5 seccion-libro d-none">
                            <div class="mb-4">
                                <h2 class="h5 fw-semibold section-green-title mb-1">2. Clasificación y ejemplares</h2>
                                <p class="small text-secondary mb-0">Selecciona su categoría, editorial, idioma y la cantidad inicial de ejemplares.</p>
                            </div>

                            <div class="row g-4 mb-4">
                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <label for="id_categoria" class="form-label fw-medium mb-0">Categoría *</label>
                                        <a href="categorias.php" class="link-add-catalog">+ Nueva categoría</a>
                                    </div>
                                    <select name="id_categoria" id="id_categoria" class="form-select">
                                        <option value="0">Selecciona una categoría</option>
                                        <?php while ($cat = mysqli_fetch_assoc($resCategorias)): ?>
                                            <option value="<?= $cat['id_categoria'] ?>" <?= ((int)($_POST['id_categoria'] ?? 0) === (int)$cat['id_categoria']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cat['nombre']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                    <div id="feedback-categoria" class="invalid-feedback"></div>
                                </div>

                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <label for="id_editorial" class="form-label fw-medium mb-0">Editorial *</label>
                                        <a href="editoriales.php" class="link-add-catalog">+ Nueva editorial</a>
                                    </div>
                                    <select name="id_editorial" id="id_editorial" class="form-select">
                                        <option value="0">Selecciona una editorial</option>
                                        <?php while ($ed = mysqli_fetch_assoc($resEditoriales)): ?>
                                            <option value="<?= $ed['id_editorial'] ?>" <?= ((int)($_POST['id_editorial'] ?? 0) === (int)$ed['id_editorial']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($ed['nombre_editorial']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                    <div id="feedback-editorial" class="invalid-feedback"></div>
                                </div>
                            </div>

                            <div class="row g-4">
                                <div class="col-md-4">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <label for="id_idioma" class="form-label fw-medium mb-0">Idioma *</label>
                                        <a href="idiomas.php" class="link-add-catalog">+ Nuevo idioma</a>
                                    </div>
                                    <select name="id_idioma" id="id_idioma" class="form-select">
                                        <option value="0">Selecciona un idioma</option>
                                        <?php while ($idm = mysqli_fetch_assoc($resIdiomas)): ?>
                                            <option value="<?= $idm['id_idioma'] ?>" <?= ((int)($_POST['id_idioma'] ?? 0) === (int)$idm['id_idioma']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($idm['nombre_idioma']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                    <div id="feedback-idioma" class="invalid-feedback"></div>
                                </div>

                                <div class="col-md-4">
                                    <label for="paginas" class="form-label fw-medium mb-2">Número de páginas</label>
                                    <input type="number" min="1" name="paginas" id="paginas" class="form-control" placeholder="Ej. 320" value="<?= htmlspecialchars($_POST['paginas'] ?? '') ?>" />
                                    <div id="feedback-paginas" class="invalid-feedback"></div>
                                </div>

                                <div class="col-md-4">
                                    <label for="ejemplares" class="form-label fw-medium mb-2">Ejemplares iniciales *</label>
                                    <input type="number" min="0" name="ejemplares" id="ejemplares" class="form-control" value="<?= htmlspecialchars($_POST['ejemplares'] ?? '1') ?>" />
                                    <div id="feedback-ejemplares" class="invalid-feedback"></div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between pt-4 mt-4 border-top">
                                <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-identificacion">
                                    <svg class="icon"><use href="#i-arrow-left" /></svg> Anterior
                                </button>
                                <button type="button" class="btn btn-brand btn-ir-seccion" data-destino="sec-publicacion">
                                    Siguiente: Publicación <svg class="icon"><use href="#i-arrow-right" /></svg>
                                </button>
                            </div>
                        </section>

                        <section id="sec-publicacion" class="panel p-4 p-lg-5 seccion-libro d-none">
                            <div class="mb-4">
                                <h2 class="h5 fw-semibold section-green-title mb-1">3. Publicación en catálogo</h2>
                                <p class="small text-secondary mb-0">Sube una portada opcional y redacta una breve sinopsis para los lectores.</p>
                            </div>

                            <div class="row g-4">
                                <div class="col-lg-6">
                                    <label for="portada" class="form-label fw-medium">Imagen de portada (opcional)</label>
                                    <input type="file" name="portada" id="portada" class="form-control" accept="image/jpeg, image/png, image/webp" />
                                    <div class="form-text mt-2">Formatos permitidos: JPG, PNG o WEBP (máximo 2 MB). Si no subes imagen se mostrará una portada institucional.</div>
                                </div>

                                <div class="col-lg-6">
                                    <label for="sinopsis" class="form-label fw-medium">Sinopsis</label>
                                    <textarea name="sinopsis" id="sinopsis" rows="4" maxlength="1000" class="form-control" placeholder="Escribe brevemente de qué trata el libro"><?= htmlspecialchars($_POST['sinopsis'] ?? '') ?></textarea>
                                    <p id="contador-sinopsis" class="small text-secondary text-end mt-1 mb-0">0 / 1,000 caracteres</p>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-4 mt-4 border-top">
                                <div class="form-check mb-0">
                                    <?php
                                    $marcarPublicado = ($_SERVER['REQUEST_METHOD'] === 'POST') ? isset($_POST['publicado']) : true;
                                    ?>
                                    <input type="checkbox" name="publicado" id="publicado" class="form-check-input" value="1" <?= $marcarPublicado ? 'checked' : '' ?> />
                                    <label for="publicado" class="form-check-label fw-medium">Publicar inmediatamente en el catálogo</label>
                                    <span class="small text-secondary d-block">Si lo desmarcas, quedará guardado en inventario sin mostrarse a los lectores.</span>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-clasificacion">
                                        <svg class="icon"><use href="#i-arrow-left" /></svg> Anterior
                                    </button>
                                    <button type="submit" class="btn btn-brand px-4 py-2">Guardar libro</button>
                                </div>
                            </div>
                        </section>
                    </form>
                </div>
            </main>
        </div>

        <script src="./js/ver_password.js"></script>
        <script src="./js/validar_libro.js?v=<?= $verJsLibro ?>"></script>
        <script src="./js/bootstrap.bundle.min.js"></script>
    </body>
</html>