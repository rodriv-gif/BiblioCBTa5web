<?php
// Carpeta de imágenes (portadas y logo). La web y la app móvil usan la misma.
// En el hosting está junto a la web: /bibliocbta5/upload. En local está dentro del proyecto: upload.
$carpeta_hosting = __DIR__ . "/../../bibliocbta5/upload/";

if (is_dir($carpeta_hosting)) {
    define("RUTA_UPLOAD", $carpeta_hosting);
    define("URL_UPLOAD", "/bibliocbta5/upload/");
} else {
    define("RUTA_UPLOAD", __DIR__ . "/../upload/");
    define("URL_UPLOAD", "./upload/");
}

// Archivo físico de una ruta guardada en la BD (ej. "upload/biblioteca/logo.jpg"). Devuelve "" si no sirve.
function archivo_upload($ruta)
{
    $ruta = ltrim(str_replace("\\", "/", trim((string) $ruta)), "/");

    if (strpos($ruta, "upload/") !== 0 || strpos($ruta, "..") !== false) {
        return "";
    }

    return RUTA_UPLOAD . substr($ruta, 7);
}

// Dirección para mostrar una imagen guardada en la BD. Si no existe el archivo devuelve $predeterminada.
function url_upload($ruta, $predeterminada)
{
    $archivo = archivo_upload($ruta);

    if ($archivo === "" || !is_file($archivo)) {
        return $predeterminada;
    }

    $ruta = ltrim(str_replace("\\", "/", trim((string) $ruta)), "/");

    // El número al final evita que el navegador muestre la imagen anterior
    return URL_UPLOAD . substr($ruta, 7) . "?v=" . filemtime($archivo);
}
