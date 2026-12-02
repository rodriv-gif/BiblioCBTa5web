<?php
$host = "srv638.hstgr.io";
$db = "u408544566_biblioCBTa5";
$user = "u408544566_biblioteca5"; // Cambia esto si tu MySQL tiene otro usuario
$pass = "Cbta1245";     // Cambia esto si tu MySQL tiene contrasenia

// Crea la conexión MySQLi procedimental y define las rutas donde se guardan las portadas
$conexion = mysqli_connect($host, $user, $pass, $db);
if (!$conexion) {
    die("Error de conexión: " . mysqli_connect_error());
}
mysqli_set_charset($conexion, "utf8mb4");
require_once __DIR__ . "/rutas.php";
$dirPortadas = RUTA_UPLOAD . 'libros/principales/';
$urlPortadas = URL_UPLOAD . 'libros/principales/';
