<?php
session_start();

// Candado de seguridad: solo permite el acceso si hay sesión de bibliotecario activa
if (!isset($_SESSION['id_bibliotecario'])) {
    header('Location: login.php?error=acceso_denegado');
    exit;
}

require_once __DIR__ . '/config/conexion.php';
$pagina_activa = "inventario_libros.php";

// Recibe los parámetros de búsqueda, categoría y número de página desde la URL
$busqueda     = trim($_GET['q'] ?? '');
$idCategoria  = (isset($_GET['categoria']) && is_numeric($_GET['categoria'])) ? (int)$_GET['categoria'] : 0;
$paginaActual = (isset($_GET['p']) && is_numeric($_GET['p']) && (int)$_GET['p'] > 0) ? (int)$_GET['p'] : 1;
$esAjax       = (isset($_GET['ajax']) && $_GET['ajax'] === '1');
$porPagina    = 6;
$like         = '%' . $busqueda . '%';

// Cuenta el total de libros activos que coinciden con el filtro para calcular las páginas
$sqlConteo = "SELECT COUNT(DISTINCT l.id_libro) AS total
              FROM tbllibros l
              INNER JOIN tblcategorias c ON c.id_categoria = l.id_categoria
              LEFT JOIN tbllibro_autor la ON la.id_libro = l.id_libro
              LEFT JOIN tblautores a ON a.id_autor = la.id_autor
              WHERE l.estado = 'Activo'
                AND (? = '' OR l.titulo_libro LIKE ? OR l.ISBN LIKE ? OR c.nombre LIKE ? OR CONCAT_WS(' ', a.nombre, a.apellido_paterno, a.apellido_materno) LIKE ?)
                AND (? = 0 OR l.id_categoria = ?)";

$totalLibros = 0;
$stmtConteo  = mysqli_prepare($conexion, $sqlConteo);
if ($stmtConteo) {
    mysqli_stmt_bind_param($stmtConteo, "sssssii", $busqueda, $like, $like, $like, $like, $idCategoria, $idCategoria);
    mysqli_stmt_execute($stmtConteo);
    $resConteo = mysqli_stmt_get_result($stmtConteo);
    if ($filaConteo = mysqli_fetch_assoc($resConteo)) {
        $totalLibros = (int)$filaConteo['total'];
    }
    mysqli_stmt_close($stmtConteo);
}

$totalPaginas = $totalLibros > 0 ? (int)ceil($totalLibros / $porPagina) : 1;
if ($paginaActual > $totalPaginas) {
    $paginaActual = $totalPaginas;
}
$offset = ($paginaActual - 1) * $porPagina;

// Consulta los libros con su total de ejemplares físicos y cuántos están prestados o reservados
$sql = "SELECT l.id_libro, l.titulo_libro, l.ISBN, c.nombre AS categoria,
        pc.portada, COALESCE(pc.publicado, 0) AS publicado,
        GROUP_CONCAT(DISTINCT CONCAT_WS(' ', a.nombre, a.apellido_paterno, a.apellido_materno) SEPARATOR ', ') AS autor,
        (SELECT COUNT(*) FROM tblejemplares e WHERE e.id_libro = l.id_libro AND e.estado = 'Activo') AS total_ejemplares,
        (SELECT COUNT(*) FROM tblejemplares e
         WHERE e.id_libro = l.id_libro AND e.estado = 'Activo'
           AND e.id_ejemplar IN (SELECT p.id_ejemplar FROM tblprestamos p WHERE p.id_estado_prestamo IN (1, 3))) AS prestados,
        (SELECT COUNT(*) FROM tblejemplares e
         WHERE e.id_libro = l.id_libro AND e.estado = 'Activo'
           AND e.id_ejemplar IN (SELECT r.id_ejemplar FROM tblreservas r WHERE r.id_estado_reserva = 1)) AS reservados
        FROM tbllibros l
        INNER JOIN tblcategorias c ON c.id_categoria = l.id_categoria
        LEFT JOIN tblpublicacion_catalogo pc ON pc.id_libro = l.id_libro
        LEFT JOIN tbllibro_autor la ON la.id_libro = l.id_libro
        LEFT JOIN tblautores a ON a.id_autor = la.id_autor
        WHERE l.estado = 'Activo'
          AND (? = '' OR l.titulo_libro LIKE ? OR l.ISBN LIKE ? OR c.nombre LIKE ? OR CONCAT_WS(' ', a.nombre, a.apellido_paterno, a.apellido_materno) LIKE ?)
          AND (? = 0 OR l.id_categoria = ?)
        GROUP BY l.id_libro, l.titulo_libro, l.ISBN, c.nombre, pc.portada, pc.publicado
        ORDER BY l.id_libro DESC
        LIMIT ? OFFSET ?";

$resultado = false;
$stmt      = mysqli_prepare($conexion, $sql);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "sssssiiii", $busqueda, $like, $like, $like, $like, $idCategoria, $idCategoria, $porPagina, $offset);
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);
}

// Si es carga normal de página, consulta categorías e imprime el diseño principal
if (!$esAjax):
    $sqlCategorias = "SELECT id_categoria, nombre FROM tblcategorias ORDER BY nombre ASC";
    $resCategorias = mysqli_query($conexion, $sqlCategorias);
    $verCssBiblio  = file_exists(__DIR__ . '/css/bibliotecario.css') ? filemtime(__DIR__ . '/css/bibliotecario.css') : '4';
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Inventario de libros - Biblioteca Escolar CBTa No. 5</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />
        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/estilos.css" />
        <link rel="stylesheet" href="./css/bibliotecario.css?v=<?= $verCssBiblio ?>" />
    </head>

    <body class="d-flex flex-column min-vh-100">
        <?php include "includes/iconos.php"; ?>
        <?php include "includes/iconos_catalogo.php"; ?>

        <div class="admin-layout flex-grow-1">
            <?php include "includes/sidebar_bibliotecario.php"; ?>

            <main class="admin-main">
                <div class="admin-content">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                        <div>
                            <h1 class="page-title">Inventario de libros</h1>
                            <p class="page-subtitle mb-0">Los libros se guardan una sola vez y sus ejemplares físicos son los que se reservan o prestan.</p>
                        </div>
                        <a href="libro_agregar.php" class="btn btn-brand">
                            <svg class="icon"><use href="#i-plus" /></svg> Dar de alta libro
                        </a>
                    </div>

                    <?php if (isset($_GET['guardado'])): ?>
                        <div class="alert alert-success py-2">El libro y sus ejemplares iniciales se registraron correctamente.</div>
                    <?php elseif (isset($_GET['actualizado'])): ?>
                        <div class="alert alert-success py-2">Los datos del libro se actualizaron correctamente.</div>
                    <?php elseif (isset($_GET['eliminado'])): ?>
                        <div class="alert alert-warning py-2">El libro fue eliminado del inventario y del catálogo.</div>
                    <?php elseif (isset($_GET['en_uso'])): ?>
                        <div class="alert alert-danger py-2">No se puede eliminar este libro porque tiene ejemplares prestados o reservados en curso.</div>
                    <?php endif; ?>

                    <form id="formInventario" method="GET" action="inventario_libros.php" class="panel p-3 mb-4">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-7">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0">
                                        <svg class="icon text-secondary"><use href="#i-search" /></svg>
                                    </span>
                                    <input
                                        type="search"
                                        name="q"
                                        id="buscadorInventario"
                                        class="form-control border-start-0"
                                        value="<?= htmlspecialchars($busqueda) ?>"
                                        placeholder="Escribe título, autor, categoría o ISBN..."
                                        autocomplete="off"
                                    />
                                </div>
                            </div>

                            <div class="col-md-5 d-flex gap-2">
                                <select name="categoria" id="categoriaInventario" class="form-select flex-grow-1" aria-label="Filtrar por categoría">
                                    <option value="0">Todas las categorías</option>
                                    <?php if ($resCategorias && mysqli_num_rows($resCategorias) > 0): ?>
                                        <?php while ($cat = mysqli_fetch_assoc($resCategorias)): ?>
                                            <option value="<?= $cat['id_categoria'] ?>" <?= $idCategoria === (int)$cat['id_categoria'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cat['nombre']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    <?php endif; ?>
                                </select>

                                <a
                                    href="inventario_libros.php"
                                    id="btnLimpiarInventario"
                                    class="btn btn-outline-brand text-nowrap <?= ($busqueda === '' && $idCategoria === 0) ? 'd-none' : '' ?>"
                                >
                                    Limpiar
                                </a>
                            </div>
                        </div>
                    </form>

                    <div id="resultadosInventario">
<?php endif; ?>
                        <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                            <span class="small text-secondary">Mostrando <?= $resultado ? mysqli_num_rows($resultado) : 0 ?> de <?= $totalLibros ?> libros</span>
                            <span class="small text-secondary">Página <?= $paginaActual ?> de <?= $totalPaginas ?></span>
                        </div>

                        <section class="panel overflow-hidden">
                            <div class="table-responsive">
                                <table class="table table-hover table-lib align-middle">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Libro</th>
                                            <th>Categoría</th>
                                            <th class="text-nowrap">Ejemplares</th>
                                            <th>Catálogo</th>
                                            <th class="text-end">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($resultado && mysqli_num_rows($resultado) > 0): ?>
                                            <?php while ($libro = mysqli_fetch_assoc($resultado)): ?>
                                                <?php
                                                $nombrePortada = str_replace('libro_', 'libro', $libro['portada'] ?? '');
                                                $rutaPortada   = ($nombrePortada !== '') ? $dirPortadas . $nombrePortada : '';
                                                $tienePortada  = ($rutaPortada !== '' && file_exists($rutaPortada));
                                                $autorTexto    = trim($libro['autor'] ?? '') !== '' ? $libro['autor'] : 'Sin autor';
                                                $totalEj       = (int)$libro['total_ejemplares'];
                                                $prestadosEj   = (int)$libro['prestados'];
                                                $reservadosEj  = (int)$libro['reservados'];
                                                $enUsoEj       = $prestadosEj + $reservadosEj;
                                                $disponiblesEj = max(0, $totalEj - $enUsoEj);

                                                if ($totalEj === 0) {
                                                    $subEjemplares = 'Sin copias registradas';
                                                } elseif ($enUsoEj === 0) {
                                                    $subEjemplares = $totalEj . ($totalEj === 1 ? ' copia en total' : ' copias en total');
                                                } else {
                                                    $partesUso = [$totalEj . ' total'];
                                                    if ($prestadosEj > 0) {
                                                        $partesUso[] = $prestadosEj . ($prestadosEj === 1 ? ' prestado' : ' prestados');
                                                    }
                                                    if ($reservadosEj > 0) {
                                                        $partesUso[] = $reservadosEj . ($reservadosEj === 1 ? ' reservado' : ' reservados');
                                                    }
                                                    $subEjemplares = implode(' · ', $partesUso);
                                                }
                                                ?>
                                                <tr>
                                                    <td class="fw-semibold"><?= $libro['id_libro'] ?></td>
                                                    <td>
                                                        <div class="d-flex align-items-center gap-3">
                                                            <?php if ($tienePortada): ?>
                                                                <img
                                                                    src="<?= htmlspecialchars($urlPortadas . $nombrePortada) ?>"
                                                                    alt="Portada"
                                                                    width="44"
                                                                    height="62"
                                                                    loading="lazy"
                                                                    class="thumb-cover"
                                                                />
                                                            <?php else: ?>
                                                                <div class="thumb-cover">CBTa</div>
                                                            <?php endif; ?>
                                                            <div>
                                                                <span class="fw-semibold"><?= htmlspecialchars($libro['titulo_libro']) ?></span>
                                                                <span class="sub"><?= htmlspecialchars($autorTexto) ?> · ISBN: <?= htmlspecialchars($libro['ISBN']) ?></span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td><?= htmlspecialchars($libro['categoria']) ?></td>
                                                    <td class="text-nowrap">
                                                        <span class="fw-semibold section-green-title"><?= $disponiblesEj ?> <?= $disponiblesEj === 1 ? 'disponible' : 'disponibles' ?></span>
                                                        <span class="sub"><?= htmlspecialchars($subEjemplares) ?></span>
                                                    </td>
                                                    <td>
                                                        <?php if ((int)$libro['publicado'] === 1): ?>
                                                            <span class="tag tag-ok">
                                                                <svg class="icon"><use href="#i-circle-check" /></svg> Publicado
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="tag tag-off">
                                                                <svg class="icon"><use href="#i-circle-x" /></svg> No publicado
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-end text-nowrap">
                                                        <a href="libro_editar.php?id=<?= $libro['id_libro'] ?>" class="btn btn-outline-brand btn-sm me-1">
                                                            <svg class="icon"><use href="#i-pencil" /></svg> Editar
                                                        </a>
                                                        <a
                                                            href="libro_eliminar.php?id=<?= $libro['id_libro'] ?>"
                                                            class="btn btn-danger-soft btn-sm"
                                                            onclick="return confirm('¿Seguro que deseas eliminar el libro: <?= htmlspecialchars($libro['titulo_libro'], ENT_QUOTES) ?>?');"
                                                        >
                                                            <svg class="icon"><use href="#i-trash" /></svg> Eliminar
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endwhile; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="6" class="text-center py-4 text-muted">No hay libros registrados con los filtros seleccionados.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <?php if ($totalPaginas > 1): ?>
                            <nav class="pagination-admin d-flex justify-content-center mt-4" aria-label="Paginación de inventario">
                                <ul class="pagination mb-0">
                                    <li class="page-item <?= $paginaActual <= 1 ? 'disabled' : '' ?>">
                                        <a class="page-link" data-page="<?= $paginaActual - 1 ?>" href="inventario_libros.php?q=<?= urlencode($busqueda) ?>&categoria=<?= $idCategoria ?>&p=<?= $paginaActual - 1 ?>">
                                            <svg class="icon"><use href="#i-arrow-left" /></svg> Anterior
                                        </a>
                                    </li>

                                    <?php for ($i = 1; $i <= $totalPaginas; $i++): ?>
                                        <li class="page-item <?= $i === $paginaActual ? 'active' : '' ?>">
                                            <a class="page-link" data-page="<?= $i ?>" href="inventario_libros.php?q=<?= urlencode($busqueda) ?>&categoria=<?= $idCategoria ?>&p=<?= $i ?>"><?= $i ?></a>
                                        </li>
                                    <?php endfor; ?>

                                    <li class="page-item <?= $paginaActual >= $totalPaginas ? 'disabled' : '' ?>">
                                        <a class="page-link" data-page="<?= $paginaActual + 1 ?>" href="inventario_libros.php?q=<?= urlencode($busqueda) ?>&categoria=<?= $idCategoria ?>&p=<?= $paginaActual + 1 ?>">
                                            Siguiente <svg class="icon"><use href="#i-arrow-right" /></svg>
                                        </a>
                                    </li>
                                </ul>
                            </nav>
                        <?php endif; ?>
<?php
if ($stmt) {
    mysqli_stmt_close($stmt);
}

// Si la petición fue en vivo desde JS, devuelve solo la tabla y paginación actualizadas
if ($esAjax) {
    exit;
}
?>
                    </div>
                </div>
            </main>
        </div>

        <script src="./js/bootstrap.bundle.min.js"></script>
        <script src="./js/ver_password.js"></script>
        <script src="./js/inventario_libros.js?v=2"></script>
    </body>
</html>