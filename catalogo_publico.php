<?php
require "includes/sesion.php";

// Quien ya inició sesión usa el catálogo de su cuenta
if (es_lector() || isset($_SESSION["id_bibliotecario"])) {
    header("Location: catalogo.php");
    exit;
}

require "config/conexion.php"; // aquí viene la conexión $conexion
require "includes/utiles.php";
require "includes/consultas_catalogo_publico.php";
$pagina_activa = "";

// Búsqueda que escribió el lector
$busqueda = trim($_GET["q"] ?? "");
$id_categoria = (int) ($_GET["categoria"] ?? 0);
$categorias = categorias_publicas($conexion);

// Página que se pidió, sin pasarse del total
$total_libros = contar_libros_publicos($conexion, $busqueda, $id_categoria);
$total_paginas = max(1, (int) ceil($total_libros / LIBROS_POR_PAGINA));
$pagina = max(1, min((int) ($_GET["p"] ?? 1), $total_paginas));
$libros = libros_publicos($conexion, $pagina, $busqueda, $id_categoria);

// La búsqueda en vivo pide solo los resultados, sin el resto de la página
if (($_GET["ajax"] ?? "") === "1") {
    include "includes/catalogo_publico_resultados.php";
    exit;
}
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Catálogo - Biblioteca Escolar CBTa No. 5</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />
        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/inicio.css" />
        <link rel="stylesheet" href="./css/catalogo_publico.css" />
        <link rel="stylesheet" href="./css/footer.css" />
    </head>

    <body class="d-flex flex-column min-vh-100">
        <?php include "includes/iconos.php"; ?>
        <?php include "includes/iconos_catalogo.php"; ?>
        <?php include "includes/header.php"; ?>

        <main class="flex-grow-1">
            <section class="section-block">
                <div class="container">
                    <a href="index.php" class="back-link mb-3">
                        <svg class="icon"><use href="#i-arrow-left" /></svg> Volver al inicio
                    </a>

                    <h1 class="section-title">Catálogo de libros</h1>
                    <p class="section-subtitle">Busca por título, autor, categoría o ISBN y entra a un libro para ver su detalle.</p>

                    <form action="catalogo_publico.php" method="get" id="searchForm" class="row g-2 mb-4">
                        <div class="col-md-6 col-lg-7">
                            <input
                                type="search"
                                id="searchInput"
                                name="q"
                                class="form-control"
                                autocomplete="off"
                                value="<?= e($busqueda) ?>"
                                placeholder="Busca por título, autor, categoría o ISBN"
                                aria-label="Buscar libro"
                            />
                        </div>
                        <div class="col-md-4 col-lg-3">
                            <select name="categoria" id="categorySelect" class="form-select" aria-label="Categoría">
                                <option value="0">Todas las categorías</option>
                                <?php foreach ($categorias as $categoria): ?>
                                    <option value="<?= (int) $categoria["id_categoria"] ?>" <?= $id_categoria === (int) $categoria["id_categoria"] ? "selected" : "" ?>>
                                        <?= e($categoria["nombre"]) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2 col-lg-2 d-grid">
                            <button type="submit" class="btn btn-brand">Buscar</button>
                        </div>
                    </form>

                    <div id="catalogResults">
                        <?php include "includes/catalogo_publico_resultados.php"; ?>
                    </div>
                </div>
            </section>
        </main>

        <?php include "includes/footer.php"; ?>
        <script src="./js/bootstrap.bundle.min.js"></script>
        <script src="./js/catalogo_publico.js"></script>
    </body>
</html>
