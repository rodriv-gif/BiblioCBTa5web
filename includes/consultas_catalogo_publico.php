<?php
// Consultas del catálogo público (lo ve cualquier visitante, sin iniciar sesión).
// Usa los ayudantes de includes/bd.php (MySQLi procedimental con la conexión $conexion).
require_once __DIR__ . "/bd.php";

// 6 columnas por 3 filas
const LIBROS_POR_PAGINA = 18;

// Condición de búsqueda: título, ISBN, categoría o autor, y categoría elegida (0 = todas)
const FILTRO_CATALOGO = "l.estado = 'Activo' AND pc.publicado = 1
    AND (? = '' OR l.titulo_libro LIKE ? OR l.ISBN LIKE ? OR c.nombre LIKE ?
         OR CONCAT_WS(' ', a.nombre, a.apellido_paterno, a.apellido_materno) LIKE ?)
    AND (? = 0 OR l.id_categoria = ?)";

const UNIONES_CATALOGO = "FROM tbllibros l
    INNER JOIN tblpublicacion_catalogo pc ON pc.id_libro = l.id_libro
    INNER JOIN tblcategorias c ON c.id_categoria = l.id_categoria
    LEFT JOIN tbllibro_autor la ON la.id_libro = l.id_libro
    LEFT JOIN tblautores a ON a.id_autor = la.id_autor";

// Parámetros del filtro, en el orden de las condiciones
function parametros_catalogo($busqueda, $id_categoria)
{
    // Los símbolos % y _ que escriba el lector se buscan tal cual, no como comodines
    $texto = str_replace(["\\", "%", "_"], ["\\\\", "\\%", "\\_"], $busqueda);
    $like = "%" . $texto . "%";

    return [$busqueda, $like, $like, $like, $like, $id_categoria, $id_categoria];
}

// Categorías para el filtro
function categorias_publicas($conexion)
{
    return consultar($conexion, "SELECT id_categoria, nombre FROM tblcategorias ORDER BY nombre ASC");
}

// Total de libros que cumplen la búsqueda
function contar_libros_publicos($conexion, $busqueda, $id_categoria)
{
    return (int) consultar_valor(
        $conexion,
        "SELECT COUNT(DISTINCT l.id_libro) " . UNIONES_CATALOGO . " WHERE " . FILTRO_CATALOGO,
        parametros_catalogo($busqueda, $id_categoria)
    );
}

// Libros de una página, en orden alfabético
function libros_publicos($conexion, $pagina, $busqueda, $id_categoria)
{
    $parametros = parametros_catalogo($busqueda, $id_categoria);
    $parametros[] = LIBROS_POR_PAGINA;
    $parametros[] = ($pagina - 1) * LIBROS_POR_PAGINA;

    return consultar(
        $conexion,
        "SELECT l.id_libro, l.titulo_libro, pc.portada, c.nombre AS categoria "
        . UNIONES_CATALOGO . " WHERE " . FILTRO_CATALOGO
        . " GROUP BY l.id_libro, l.titulo_libro, pc.portada, c.nombre
            ORDER BY l.titulo_libro ASC
            LIMIT ? OFFSET ?",
        $parametros
    );
}

// Dirección de cada página, conservando lo que se buscó
function enlace_pagina($numero, $busqueda, $id_categoria)
{
    return "catalogo_publico.php?" . http_build_query(["q" => $busqueda, "categoria" => $id_categoria, "p" => $numero]);
}
