<?php
// Resultados del catálogo público: cantidad, libros y paginación.
// Los usa catalogo_publico.php y también la búsqueda en vivo (ajax=1).
?>
<p class="text-secondary small mb-3"><?= plural($total_libros, "libro", "libros") ?>, ordenados por título</p>

<div class="row row-cols-2 row-cols-md-3 row-cols-lg-6 g-3">
    <?php foreach ($libros as $libro): ?>
        <?php
        $nombre_portada = str_replace("libro_", "libro", $libro["portada"] ?? "");
        $tiene_portada = $nombre_portada !== "" && file_exists($dirPortadas . $nombre_portada);
        ?>
        <div class="col">
            <a href="detalle_libro.php?id=<?= (int) $libro["id_libro"] ?>" class="book-card d-block text-decoration-none">
                <?php if ($tiene_portada): ?>
                    <img src="<?= e($urlPortadas . $nombre_portada) ?>" alt="Portada de <?= e($libro["titulo_libro"]) ?>" class="book-cover w-100" />
                <?php else: ?>
                    <div class="book-cover w-100 d-flex align-items-center justify-content-center text-center"><?= e($libro["titulo_libro"]) ?></div>
                <?php endif; ?>
                <h2 class="book-title"><?= e($libro["titulo_libro"]) ?></h2>
                <p class="book-category"><?= e($libro["categoria"]) ?></p>
            </a>
        </div>
    <?php endforeach; ?>

    <?php if (count($libros) === 0): ?>
        <div class="col-12 w-100">
            <div class="alert alert-secondary text-center mb-0">No se encontraron libros con esa búsqueda.</div>
        </div>
    <?php endif; ?>
</div>

<?php if ($total_paginas > 1): ?>
    <nav class="pagination-nav d-flex justify-content-center mt-5" aria-label="Páginas del catálogo">
        <ul class="pagination mb-0">
            <li class="page-item <?= $pagina <= 1 ? "disabled" : "" ?>">
                <a class="page-link" href="<?= enlace_pagina($pagina - 1, $busqueda, $id_categoria) ?>">
                    <svg class="icon"><use href="#i-arrow-left" /></svg> Anterior
                </a>
            </li>

            <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                <li class="page-item <?= $i === $pagina ? "active" : "" ?>">
                    <a class="page-link" href="<?= enlace_pagina($i, $busqueda, $id_categoria) ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>

            <li class="page-item <?= $pagina >= $total_paginas ? "disabled" : "" ?>">
                <a class="page-link" href="<?= enlace_pagina($pagina + 1, $busqueda, $id_categoria) ?>">
                    Siguiente <svg class="icon"><use href="#i-arrow-right" /></svg>
                </a>
            </li>
        </ul>
    </nav>
<?php endif; ?>
