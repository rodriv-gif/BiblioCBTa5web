<?php
session_start();

// Candado de seguridad: verifica que exista sesión de bibliotecario activa
if (!isset($_SESSION['id_bibliotecario'])) {
    header('Location: login.php?error=acceso_denegado');
    exit;
}

require_once __DIR__ . '/config/conexion.php';
$pagina_activa = "libro_editar.php";
$error         = '';
$errorIsbn     = '';
$idLibro       = $_GET['id'] ?? $_POST['id_libro'] ?? null;

if (!$idLibro || !is_numeric($idLibro)) {
    header('Location: inventario_libros.php');
    exit;
}
$idLibroInt = (int)$idLibro;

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

// Verifica en vivo por AJAX si el ISBN escrito ya pertenece a otro libro distinto
if (isset($_GET['ajax_isbn']) && $_GET['ajax_isbn'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    $isbnConsulta = limpiarIsbnComparacion($_GET['isbn'] ?? '');
    $respuesta    = ['duplicado' => false, 'mensaje' => ''];

    if ($isbnConsulta !== '') {
        $sqlVerif  = "SELECT id_libro, titulo_libro FROM tbllibros
                      WHERE REPLACE(REPLACE(UPPER(ISBN), '-', ''), ' ', '') = ? AND id_libro != ?
                      LIMIT 1";
        $stmtVerif = mysqli_prepare($conexion, $sqlVerif);
        if ($stmtVerif) {
            mysqli_stmt_bind_param($stmtVerif, "si", $isbnConsulta, $idLibroInt);
            mysqli_stmt_execute($stmtVerif);
            $resVerif = mysqli_stmt_get_result($stmtVerif);
            if ($libroExistente = mysqli_fetch_assoc($resVerif)) {
                $respuesta['duplicado'] = true;
                $respuesta['mensaje']   = 'Este ISBN ya pertenece a otro libro: «' . $libroExistente['titulo_libro'] . '» (ID #' . $libroExistente['id_libro'] . ').';
            }
            mysqli_stmt_close($stmtVerif);
        }
    }
    echo json_encode($respuesta);
    exit;
}

// Permite dar de baja una copia física individual siempre que no esté prestada ni reservada
if (isset($_GET['baja_ejemplar']) && is_numeric($_GET['baja_ejemplar'])) {
    $idEjBaja = (int)$_GET['baja_ejemplar'];

    $sqlOcupado = "SELECT COUNT(*) AS ocupado FROM tblejemplares e
                   WHERE e.id_ejemplar = ? AND e.id_libro = ? AND e.estado = 'Activo'
                     AND (e.id_ejemplar IN (SELECT id_ejemplar FROM tblprestamos WHERE id_estado_prestamo IN (1, 3))
                          OR e.id_ejemplar IN (SELECT id_ejemplar FROM tblreservas WHERE id_estado_reserva = 1))";
    $stmtOcup = mysqli_prepare($conexion, $sqlOcupado);
    mysqli_stmt_bind_param($stmtOcup, "ii", $idEjBaja, $idLibroInt);
    mysqli_stmt_execute($stmtOcup);
    $resOcup  = mysqli_stmt_get_result($stmtOcup);
    $filaOcup = mysqli_fetch_assoc($resOcup);
    mysqli_stmt_close($stmtOcup);

    if ((int)($filaOcup['ocupado'] ?? 0) === 0) {
        $stmtBajaEj = mysqli_prepare($conexion, "UPDATE tblejemplares SET estado = 'Inactivo' WHERE id_ejemplar = ? AND id_libro = ?");
        mysqli_stmt_bind_param($stmtBajaEj, "ii", $idEjBaja, $idLibroInt);
        mysqli_stmt_execute($stmtBajaEj);
        mysqli_stmt_close($stmtBajaEj);
        header('Location: libro_editar.php?id=' . $idLibroInt . '&ejemplar_baja=1#sec-ejemplares');
        exit;
    } else {
        header('Location: libro_editar.php?id=' . $idLibroInt . '&ejemplar_ocupado=1#sec-ejemplares');
        exit;
    }
}

// Agrega nuevos ejemplares físicos en tblejemplares para este libro ya guardado
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion_ejemplares'] ?? '') === 'agregar_ejemplares') {
    $cantidadAgregar = (int)($_POST['cantidad_agregar'] ?? 0);
    if ($cantidadAgregar <= 0 || $cantidadAgregar > 50) {
        $error = 'Ingresa una cantidad válida de ejemplares a agregar (entre 1 y 50).';
    } else {
        $stmtMax = mysqli_prepare($conexion, "SELECT COALESCE(MAX(inventario), 0) AS ultimo FROM tblejemplares WHERE id_libro = ?");
        mysqli_stmt_bind_param($stmtMax, "i", $idLibroInt);
        mysqli_stmt_execute($stmtMax);
        $resMax    = mysqli_stmt_get_result($stmtMax);
        $filaMax   = mysqli_fetch_assoc($resMax);
        $ultimoInv = (int)($filaMax['ultimo'] ?? 0);
        mysqli_stmt_close($stmtMax);

        $stmtInsEj = mysqli_prepare($conexion, "INSERT INTO tblejemplares (id_libro, inventario, fecha_adquisicion, estado) VALUES (?, ?, CURDATE(), 'Activo')");
        for ($k = 1; $k <= $cantidadAgregar; $k++) {
            $nuevoInv = $ultimoInv + $k;
            mysqli_stmt_bind_param($stmtInsEj, "ii", $idLibroInt, $nuevoInv);
            mysqli_stmt_execute($stmtInsEj);
        }
        mysqli_stmt_close($stmtInsEj);

        header('Location: libro_editar.php?id=' . $idLibroInt . '&ejemplares_ok=1#sec-ejemplares');
        exit;
    }
}

// Procesa la actualización (UPDATE) de la ficha del libro cuando se envía el formulario principal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion_ejemplares'] ?? '') === '') {
    $titulo           = trim($_POST['titulo_libro'] ?? '');
    $isbn             = trim($_POST['isbn'] ?? '');
    $paginas          = trim($_POST['paginas'] ?? '');
    $idCategoria      = (int)($_POST['id_categoria'] ?? 0);
    $idEditorial      = (int)($_POST['id_editorial'] ?? 0);
    $idIdioma         = (int)($_POST['id_idioma'] ?? 0);
    $sinopsis         = trim($_POST['sinopsis'] ?? '');
    $publicado        = isset($_POST['publicado']) ? 1 : 0;
    $portada          = $_FILES['portada'] ?? null;
    $autoresRecibidos = $_POST['autores'] ?? [];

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

    if (empty($titulo) || empty($isbn) || $idCategoria <= 0 || $idEditorial <= 0 || $idIdioma <= 0 || count($autoresLimpios) === 0) {
        $error = 'Todos los campos obligatorios deben completarse.';
    } elseif ($mensajeFormatoIsbn !== '') {
        $errorIsbn = $mensajeFormatoIsbn;
        $error     = $mensajeFormatoIsbn;
    } elseif ($paginas !== '' && (!is_numeric($paginas) || (int)$paginas <= 0)) {
        $error = 'El número de páginas debe ser mayor a 0.';
    } else {
        $isbnComparar = limpiarIsbnComparacion($isbn);
        $sqlIsbn      = "SELECT id_libro, titulo_libro FROM tbllibros
                         WHERE REPLACE(REPLACE(UPPER(ISBN), '-', ''), ' ', '') = ? AND id_libro != ?
                         LIMIT 1";
        $stmtIsbn = mysqli_prepare($conexion, $sqlIsbn);
        mysqli_stmt_bind_param($stmtIsbn, "si", $isbnComparar, $idLibroInt);
        mysqli_stmt_execute($stmtIsbn);
        $resIsbn = mysqli_stmt_get_result($stmtIsbn);
        if ($dup = mysqli_fetch_assoc($resIsbn)) {
            $errorIsbn = 'Este ISBN ya pertenece a otro libro: «' . $dup['titulo_libro'] . '» (ID #' . $dup['id_libro'] . ').';
            $error     = $errorIsbn;
        }
        mysqli_stmt_close($stmtIsbn);
    }

    // Consulta la portada actual para conservarla o sustituirla si suben una nueva
    $portadaActual = null;
    $stmtPort      = mysqli_prepare($conexion, "SELECT portada FROM tblpublicacion_catalogo WHERE id_libro = ?");
    mysqli_stmt_bind_param($stmtPort, "i", $idLibroInt);
    mysqli_stmt_execute($stmtPort);
    $resPort = mysqli_stmt_get_result($stmtPort);
    if ($filaPort = mysqli_fetch_assoc($resPort)) {
        $portadaActual = $filaPort['portada'];
    }
    mysqli_stmt_close($stmtPort);

    $portadaFinal = $portadaActual;
    if (empty($error) && $portada && $portada['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($portada['error'] !== UPLOAD_ERR_OK) {
            $error = 'Ocurrió un error al subir la nueva portada.';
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
                $nombreNuevo = 'libro' . $idLibroInt . '.' . $ext;
                if (!file_exists($dirPortadas)) {
                    mkdir($dirPortadas, 0777, true);
                }

                $anteriorLimpia = str_replace('libro_', 'libro', $portadaActual ?? '');
                if ($anteriorLimpia !== '' && $anteriorLimpia !== $nombreNuevo && file_exists($dirPortadas . $anteriorLimpia)) {
                    unlink($dirPortadas . $anteriorLimpia);
                }

                if (move_uploaded_file($portada['tmp_name'], $dirPortadas . $nombreNuevo)) {
                    $portadaFinal = $nombreNuevo;
                } else {
                    $error = 'No se pudo guardar la nueva portada en el servidor.';
                }
            }
        }
    }

    // Actualiza los datos en tbllibros, reemplaza los autores en tbllibro_autor y actualiza publicación
    if (empty($error)) {
        $paginasInt = ($paginas !== '') ? (int)$paginas : null;
        $sqlUpd     = "UPDATE tbllibros SET id_editorial = ?, id_categoria = ?, id_idioma = ?, titulo_libro = ?, paginas = ?, ISBN = ? WHERE id_libro = ?";
        $stmtUpd    = mysqli_prepare($conexion, $sqlUpd);

        if ($stmtUpd) {
            mysqli_stmt_bind_param($stmtUpd, "iiisisi", $idEditorial, $idCategoria, $idIdioma, $titulo, $paginasInt, $isbn, $idLibroInt);
            if (mysqli_stmt_execute($stmtUpd)) {
                mysqli_stmt_close($stmtUpd);

                $stmtDelAut = mysqli_prepare($conexion, "DELETE FROM tbllibro_autor WHERE id_libro = ?");
                mysqli_stmt_bind_param($stmtDelAut, "i", $idLibroInt);
                mysqli_stmt_execute($stmtDelAut);
                mysqli_stmt_close($stmtDelAut);

                $stmtInsAut = mysqli_prepare($conexion, "INSERT INTO tbllibro_autor (id_libro, id_autor) VALUES (?, ?)");
                foreach ($autoresLimpios as $idAutorGuardar) {
                    mysqli_stmt_bind_param($stmtInsAut, "ii", $idLibroInt, $idAutorGuardar);
                    mysqli_stmt_execute($stmtInsAut);
                }
                mysqli_stmt_close($stmtInsAut);

                $stmtExistePub = mysqli_prepare($conexion, "SELECT id_libro FROM tblpublicacion_catalogo WHERE id_libro = ?");
                mysqli_stmt_bind_param($stmtExistePub, "i", $idLibroInt);
                mysqli_stmt_execute($stmtExistePub);
                $resExistePub     = mysqli_stmt_get_result($stmtExistePub);
                $tieneRegistroPub = mysqli_fetch_assoc($resExistePub);
                mysqli_stmt_close($stmtExistePub);

                if ($tieneRegistroPub) {
                    $sqlPub  = "UPDATE tblpublicacion_catalogo SET portada = ?, sinopsis = ?, publicado = ?, fecha_publicacion = NOW() WHERE id_libro = ?";
                    $stmtPub = mysqli_prepare($conexion, $sqlPub);
                    mysqli_stmt_bind_param($stmtPub, "ssii", $portadaFinal, $sinopsis, $publicado, $idLibroInt);
                } else {
                    $sqlPub  = "INSERT INTO tblpublicacion_catalogo (id_libro, portada, sinopsis, publicado, fecha_publicacion) VALUES (?, ?, ?, ?, NOW())";
                    $stmtPub = mysqli_prepare($conexion, $sqlPub);
                    mysqli_stmt_bind_param($stmtPub, "issi", $idLibroInt, $portadaFinal, $sinopsis, $publicado);
                }
                mysqli_stmt_execute($stmtPub);
                mysqli_stmt_close($stmtPub);

                header('Location: inventario_libros.php?categoria=' . $idCategoria . '&actualizado=1');
                exit;
            } else {
                $error = 'Error al actualizar el libro.';
            }
        }
    }
}

// Consulta los datos actuales del libro para precargar el formulario de edición
$sqlActual = "SELECT l.*, pc.portada, pc.sinopsis, COALESCE(pc.publicado, 0) AS publicado
              FROM tbllibros l
              LEFT JOIN tblpublicacion_catalogo pc ON pc.id_libro = l.id_libro
              WHERE l.id_libro = ? AND l.estado = 'Activo'";
$stmtActual = mysqli_prepare($conexion, $sqlActual);
mysqli_stmt_bind_param($stmtActual, "i", $idLibroInt);
mysqli_stmt_execute($stmtActual);
$resActual = mysqli_stmt_get_result($stmtActual);
$libro     = mysqli_fetch_assoc($resActual);
mysqli_stmt_close($stmtActual);

if (!$libro) {
    header('Location: inventario_libros.php');
    exit;
}

// Obtiene todos los autores que tiene asignados este libro actualmente
$autoresActuales = [];
$stmtAutAct      = mysqli_prepare($conexion, "SELECT id_autor FROM tbllibro_autor WHERE id_libro = ? ORDER BY id_autor ASC");
mysqli_stmt_bind_param($stmtAutAct, "i", $idLibroInt);
mysqli_stmt_execute($stmtAutAct);
$resAutAct = mysqli_stmt_get_result($stmtAutAct);
while ($filaAutAct = mysqli_fetch_assoc($resAutAct)) {
    $autoresActuales[] = (int)$filaAutAct['id_autor'];
}
mysqli_stmt_close($stmtAutAct);
if (count($autoresActuales) === 0) {
    $autoresActuales = [0];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['autores']) && is_array($_POST['autores'])) {
    $autoresActuales = array_map('intval', $_POST['autores']);
}

// Prepara el buscador rápido por categoría en la parte superior para cambiar de libro fácilmente
$catFiltro = (isset($_GET['cat_filtro']) && is_numeric($_GET['cat_filtro'])) ? (int)$_GET['cat_filtro'] : (int)$libro['id_categoria'];
$sqlRapida = "SELECT id_libro, titulo_libro FROM tbllibros WHERE estado = 'Activo' AND id_categoria = ? ORDER BY titulo_libro ASC";
$stmtRap   = mysqli_prepare($conexion, $sqlRapida);
mysqli_stmt_bind_param($stmtRap, "i", $catFiltro);
mysqli_stmt_execute($stmtRap);
$resLibrosCat = mysqli_stmt_get_result($stmtRap);

$resCategoriasFiltro = mysqli_query($conexion, "SELECT id_categoria, nombre FROM tblcategorias ORDER BY nombre ASC");
$resCategorias       = mysqli_query($conexion, "SELECT id_categoria, nombre FROM tblcategorias ORDER BY nombre ASC");
$resEditoriales      = mysqli_query($conexion, "SELECT id_editorial, nombre_editorial FROM tbleditoriales ORDER BY nombre_editorial ASC");
$resIdiomas          = mysqli_query($conexion, "SELECT id_idioma, nombre_idioma FROM tblidiomas ORDER BY nombre_idioma ASC");
$resAutores          = mysqli_query($conexion, "SELECT id_autor, CONCAT_WS(' ', nombre, apellido_paterno, apellido_materno) AS nombre_completo FROM tblautores ORDER BY nombre ASC");

$listaAutores = [];
if ($resAutores) {
    while ($filaAut = mysqli_fetch_assoc($resAutores)) {
        $listaAutores[] = $filaAut;
    }
}

// Consulta los ejemplares físicos de este libro y verifica si alguno está prestado o reservado
$sqlEjemplares = "SELECT e.id_ejemplar, e.inventario, e.fecha_adquisicion,
                  (SELECT COUNT(*) FROM tblprestamos p WHERE p.id_ejemplar = e.id_ejemplar AND p.id_estado_prestamo IN (1, 3)) AS esta_prestado,
                  (SELECT COUNT(*) FROM tblreservas r WHERE r.id_ejemplar = e.id_ejemplar AND r.id_estado_reserva = 1) AS esta_reservado
                  FROM tblejemplares e
                  WHERE e.id_libro = ? AND e.estado = 'Activo'
                  ORDER BY e.inventario ASC, e.id_ejemplar ASC";
$stmtListaEj = mysqli_prepare($conexion, $sqlEjemplares);
mysqli_stmt_bind_param($stmtListaEj, "i", $idLibroInt);
mysqli_stmt_execute($stmtListaEj);
$resEjemplares = mysqli_stmt_get_result($stmtListaEj);

$nombrePortada = str_replace('libro_', 'libro', $libro['portada'] ?? '');
$rutaPortada   = ($nombrePortada !== '') ? $dirPortadas . $nombrePortada : '';
$tienePortada  = ($rutaPortada !== '' && file_exists($rutaPortada));
$verCssBiblio  = file_exists(__DIR__ . '/css/bibliotecario.css') ? filemtime(__DIR__ . '/css/bibliotecario.css') : '5';
$verJsLibro    = file_exists(__DIR__ . '/js/validar_libro.js') ? filemtime(__DIR__ . '/js/validar_libro.js') : '4';
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Editar libro - Biblioteca Escolar CBTa No. 5</title>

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
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                        <div>
                            <h1 class="page-title">Editar libro (ID: <?= $libro['id_libro'] ?>)</h1>
                            <p class="page-subtitle mb-0">Usa el submenú izquierdo para moverte entre identificación, clasificación, publicación y ejemplares.</p>
                        </div>
                        <a href="inventario_libros.php" class="btn btn-outline-brand">
                            <svg class="icon"><use href="#i-arrow-left" /></svg> Volver al inventario
                        </a>
                    </div>

                    <div class="panel p-4 mb-4">
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <form method="GET" action="libro_editar.php">
                                    <input type="hidden" name="id" value="<?= $libro['id_libro'] ?>" />
                                    <label for="cat_filtro" class="form-label small fw-semibold mb-1">Filtrar por categoría:</label>
                                    <select name="cat_filtro" id="cat_filtro" class="form-select" onchange="this.form.submit()">
                                        <?php while ($cf = mysqli_fetch_assoc($resCategoriasFiltro)): ?>
                                            <option value="<?= $cf['id_categoria'] ?>" <?= $catFiltro === (int)$cf['id_categoria'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cf['nombre']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </form>
                            </div>

                            <div class="col-md-7">
                                <form method="GET" action="libro_editar.php">
                                    <input type="hidden" name="cat_filtro" value="<?= $catFiltro ?>" />
                                    <label for="selector_libro" class="form-label small fw-semibold mb-1">Cambiar a otro libro de esta categoría:</label>
                                    <select name="id" id="selector_libro" class="form-select" onchange="this.form.submit()">
                                        <?php if (mysqli_num_rows($resLibrosCat) > 0): ?>
                                            <?php while ($item = mysqli_fetch_assoc($resLibrosCat)): ?>
                                                <option value="<?= $item['id_libro'] ?>" <?= $idLibroInt === (int)$item['id_libro'] ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($item['titulo_libro']) ?>
                                                </option>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <option value="<?= $libro['id_libro'] ?>">No hay libros en esta categoría</option>
                                        <?php endif; ?>
                                    </select>
                                </form>
                            </div>
                        </div>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-danger py-2 mb-4"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <form id="formLibro" method="POST" action="" enctype="multipart/form-data" novalidate class="form-libro-spacious" data-url-isbn="libro_editar.php?id=<?= $libro['id_libro'] ?>">
                        <input type="hidden" name="id_libro" value="<?= $libro['id_libro'] ?>" />

                        <section id="sec-identificacion" class="panel p-4 p-lg-5 seccion-libro">
                            <div class="mb-4">
                                <h2 class="h5 fw-semibold section-green-title mb-1">1. Identificación y autores</h2>
                                <p class="small text-secondary mb-0">Modifica el título, el código ISBN o añade y quita coautores del libro.</p>
                            </div>

                            <div class="row g-4 mb-4">
                                <div class="col-lg-7">
                                    <label for="titulo_libro" class="form-label fw-medium">Título del libro *</label>
                                    <input type="text" name="titulo_libro" id="titulo_libro" class="form-control" value="<?= htmlspecialchars($_POST['titulo_libro'] ?? $libro['titulo_libro']) ?>" />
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
                                        value="<?= htmlspecialchars($_POST['isbn'] ?? $libro['ISBN']) ?>"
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
                                    <?php foreach ($autoresActuales as $indice => $autorSel): ?>
                                        <div class="fila-autor d-flex gap-2 <?= $indice > 0 ? 'mt-2' : '' ?>">
                                            <select name="autores[]" class="form-select select-autor">
                                                <option value="0">Selecciona un autor</option>
                                                <?php foreach ($listaAutores as $aut): ?>
                                                    <option value="<?= $aut['id_autor'] ?>" <?= $autorSel === (int)$aut['id_autor'] ? 'selected' : '' ?>>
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

                            <div class="d-flex flex-wrap justify-content-between gap-2 pt-4 mt-4 border-top">
                                <button type="submit" class="btn btn-brand px-4">Actualizar libro</button>
                                <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-clasificacion">
                                    Siguiente: Clasificación <svg class="icon"><use href="#i-arrow-right" /></svg>
                                </button>
                            </div>
                        </section>

                        <section id="sec-clasificacion" class="panel p-4 p-lg-5 seccion-libro d-none">
                            <div class="mb-4">
                                <h2 class="h5 fw-semibold section-green-title mb-1">2. Clasificación bibliográfica</h2>
                                <p class="small text-secondary mb-0">Actualiza la categoría, editorial, idioma o el número de páginas.</p>
                            </div>

                            <div class="row g-4 mb-4">
                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <label for="id_categoria" class="form-label fw-medium mb-0">Categoría *</label>
                                        <a href="categorias.php" class="link-add-catalog">+ Nueva categoría</a>
                                    </div>
                                    <?php $catSel = (int)($_POST['id_categoria'] ?? $libro['id_categoria']); ?>
                                    <select name="id_categoria" id="id_categoria" class="form-select">
                                        <option value="0">Selecciona una categoría</option>
                                        <?php while ($cat = mysqli_fetch_assoc($resCategorias)): ?>
                                            <option value="<?= $cat['id_categoria'] ?>" <?= $catSel === (int)$cat['id_categoria'] ? 'selected' : '' ?>>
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
                                    <?php $edSel = (int)($_POST['id_editorial'] ?? $libro['id_editorial']); ?>
                                    <select name="id_editorial" id="id_editorial" class="form-select">
                                        <option value="0">Selecciona una editorial</option>
                                        <?php while ($ed = mysqli_fetch_assoc($resEditoriales)): ?>
                                            <option value="<?= $ed['id_editorial'] ?>" <?= $edSel === (int)$ed['id_editorial'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($ed['nombre_editorial']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                    <div id="feedback-editorial" class="invalid-feedback"></div>
                                </div>
                            </div>

                            <div class="row g-4">
                                <div class="col-md-6">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <label for="id_idioma" class="form-label fw-medium mb-0">Idioma *</label>
                                        <a href="idiomas.php" class="link-add-catalog">+ Nuevo idioma</a>
                                    </div>
                                    <?php $idmSel = (int)($_POST['id_idioma'] ?? $libro['id_idioma']); ?>
                                    <select name="id_idioma" id="id_idioma" class="form-select">
                                        <option value="0">Selecciona un idioma</option>
                                        <?php while ($idm = mysqli_fetch_assoc($resIdiomas)): ?>
                                            <option value="<?= $idm['id_idioma'] ?>" <?= $idmSel === (int)$idm['id_idioma'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($idm['nombre_idioma']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                    <div id="feedback-idioma" class="invalid-feedback"></div>
                                </div>

                                <div class="col-md-6">
                                    <label for="paginas" class="form-label fw-medium mb-2">Número de páginas</label>
                                    <input type="number" min="1" name="paginas" id="paginas" class="form-control" value="<?= htmlspecialchars($_POST['paginas'] ?? ($libro['paginas'] ?? '')) ?>" />
                                    <div id="feedback-paginas" class="invalid-feedback"></div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between gap-2 pt-4 mt-4 border-top">
                                <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-identificacion">
                                    <svg class="icon"><use href="#i-arrow-left" /></svg> Anterior
                                </button>
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-brand px-4">Actualizar libro</button>
                                    <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-publicacion">
                                        Siguiente: Publicación <svg class="icon"><use href="#i-arrow-right" /></svg>
                                    </button>
                                </div>
                            </div>
                        </section>

                        <section id="sec-publicacion" class="panel p-4 p-lg-5 seccion-libro d-none">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                                <div>
                                    <h2 class="h5 fw-semibold section-green-title mb-1">3. Publicación en catálogo</h2>
                                    <p class="small text-secondary mb-0">Cambia la portada o edita la sinopsis pública del ejemplar.</p>
                                </div>
                                <?php if ((int)$libro['publicado'] === 1): ?>
                                    <span class="tag tag-ok"><svg class="icon"><use href="#i-circle-check" /></svg> Publicado</span>
                                <?php else: ?>
                                    <span class="tag tag-off"><svg class="icon"><use href="#i-circle-x" /></svg> No publicado</span>
                                <?php endif; ?>
                            </div>

                            <div class="row g-4">
                                <div class="col-lg-6">
                                    <div class="d-flex gap-3 align-items-center">
                                        <?php if ($tienePortada): ?>
                                            <img src="<?= htmlspecialchars($urlPortadas . $nombrePortada) ?>" alt="Portada actual" width="96" height="140" class="cover-mini" />
                                        <?php else: ?>
                                            <div class="cover-mini d-flex align-items-center justify-content-center text-white text-center small fw-semibold">
                                                CBTa
                                            </div>
                                        <?php endif; ?>

                                        <div class="flex-grow-1">
                                            <label for="portada" class="form-label fw-medium">Reemplazar portada</label>
                                            <input type="file" name="portada" id="portada" class="form-control" accept="image/jpeg, image/png, image/webp" />
                                            <div class="form-text mt-2">JPG, PNG o WEBP hasta 2 MB.</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-6">
                                    <label for="sinopsis" class="form-label fw-medium">Sinopsis</label>
                                    <textarea name="sinopsis" id="sinopsis" rows="4" maxlength="1000" class="form-control" placeholder="Escribe brevemente de qué trata el libro"><?= htmlspecialchars($_POST['sinopsis'] ?? ($libro['sinopsis'] ?? '')) ?></textarea>
                                    <p id="contador-sinopsis" class="small text-secondary text-end mt-1 mb-0">0 / 1,000 caracteres</p>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-4 mt-4 border-top">
                                <div class="form-check mb-0">
                                    <?php
                                    $esPublicado = ($_SERVER['REQUEST_METHOD'] === 'POST') ? isset($_POST['publicado']) : ((int)$libro['publicado'] === 1);
                                    ?>
                                    <input type="checkbox" name="publicado" id="publicado" class="form-check-input" value="1" <?= $esPublicado ? 'checked' : '' ?> />
                                    <label for="publicado" class="form-check-label fw-medium">Publicar en el catálogo</label>
                                    <span class="small text-secondary d-block">Si lo desmarcas, quedará en inventario sin mostrarse a los lectores.</span>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-clasificacion">
                                        <svg class="icon"><use href="#i-arrow-left" /></svg> Anterior
                                    </button>
                                    <button type="submit" class="btn btn-brand px-4 py-2">Actualizar libro</button>
                                    <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-ejemplares">
                                        Ejemplares <svg class="icon"><use href="#i-arrow-right" /></svg>
                                    </button>
                                </div>
                            </div>
                        </section>
                    </form>

                    <section id="sec-ejemplares" class="panel p-4 p-lg-5 seccion-libro d-none">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                            <div>
                                <h2 class="h5 fw-semibold section-green-title mb-1">4. Ejemplares físicos de este libro</h2>
                                <p class="small text-secondary mb-0">El libro se guarda una sola vez; aquí agregas o das de baja las copias físicas que sí se prestan.</p>
                            </div>

                            <form method="POST" action="libro_editar.php?id=<?= $libro['id_libro'] ?>#sec-ejemplares" class="d-flex gap-2 align-items-center">
                                <input type="hidden" name="id_libro" value="<?= $libro['id_libro'] ?>" />
                                <input type="hidden" name="accion_ejemplares" value="agregar_ejemplares" />
                                <div class="input-group">
                                    <span class="input-group-text bg-white small">Copias</span>
                                    <input type="number" name="cantidad_agregar" min="1" max="50" value="1" class="form-control" aria-label="Cantidad de ejemplares a agregar" />
                                </div>
                                <button type="submit" class="btn btn-brand text-nowrap">
                                    <svg class="icon"><use href="#i-plus" /></svg> Agregar ejemplares
                                </button>
                            </form>
                        </div>

                        <?php if (isset($_GET['ejemplares_ok'])): ?>
                            <div class="alert alert-success py-2 mb-3">Se agregaron los nuevos ejemplares físicos correctamente.</div>
                        <?php elseif (isset($_GET['ejemplar_baja'])): ?>
                            <div class="alert alert-secondary py-2 mb-3">El ejemplar físico fue dado de baja correctamente.</div>
                        <?php elseif (isset($_GET['ejemplar_ocupado'])): ?>
                            <div class="alert alert-danger py-2 mb-3">No se puede dar de baja ese ejemplar porque está prestado o reservado actualmente.</div>
                        <?php endif; ?>

                        <div class="table-responsive">
                            <table class="table table-hover table-lib align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>ID Ejemplar</th>
                                        <th>Núm. Inventario</th>
                                        <th>Fecha de alta</th>
                                        <th>Estado actual</th>
                                        <th class="text-end">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($resEjemplares && mysqli_num_rows($resEjemplares) > 0): ?>
                                        <?php while ($ej = mysqli_fetch_assoc($resEjemplares)): ?>
                                            <?php
                                            $ocupadoEj = ((int)$ej['esta_prestado'] > 0 || (int)$ej['esta_reservado'] > 0);
                                            ?>
                                            <tr>
                                                <td class="fw-semibold">#<?= (int)$ej['id_ejemplar'] ?></td>
                                                <td>Copia #<?= (int)$ej['inventario'] ?></td>
                                                <td><?= date('d/m/Y', strtotime($ej['fecha_adquisicion'])) ?></td>
                                                <td>
                                                    <?php if ((int)$ej['esta_prestado'] > 0): ?>
                                                        <span class="tag tag-off">Prestado</span>
                                                    <?php elseif ((int)$ej['esta_reservado'] > 0): ?>
                                                        <span class="tag tag-off">Reservado</span>
                                                    <?php else: ?>
                                                        <span class="tag tag-ok">Disponible</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    <?php if (!$ocupadoEj): ?>
                                                        <a
                                                            href="libro_editar.php?id=<?= $libro['id_libro'] ?>&baja_ejemplar=<?= (int)$ej['id_ejemplar'] ?>"
                                                            class="btn btn-danger-soft btn-sm"
                                                            onclick="return confirm('¿Deseas dar de baja la Copia #<?= (int)$ej['inventario'] ?> de este libro?');"
                                                        >
                                                            <svg class="icon"><use href="#i-trash" /></svg> Dar de baja
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="small text-secondary">En uso</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-muted">Este libro aún no tiene ejemplares físicos activos registrados.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex justify-content-start pt-4 mt-4 border-top">
                            <button type="button" class="btn btn-outline-brand btn-ir-seccion" data-destino="sec-publicacion">
                                <svg class="icon"><use href="#i-arrow-left" /></svg> Volver a Publicación
                            </button>
                        </div>
                    </section>
                </div>
            </main>
        </div>

        <?php
        mysqli_stmt_close($stmtRap);
        mysqli_stmt_close($stmtListaEj);
        ?>
        <script src="./js/ver_password.js"></script>
        <script src="./js/validar_libro.js?v=<?= $verJsLibro ?>"></script>
        <script src="./js/bootstrap.bundle.min.js"></script>
    </body>
</html>