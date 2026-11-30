<?php
// Inicia la sesión una sola vez y dice si quien navega es un lector
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Si pasan 15 minutos sin actividad, se borra la sesión
const TIEMPO_INACTIVIDAD = 900;

if (isset($_SESSION["ultima_actividad"]) && time() - $_SESSION["ultima_actividad"] > TIEMPO_INACTIVIDAD) {
    session_unset();
    session_destroy();
    session_start();
}

$_SESSION["ultima_actividad"] = time();

function es_lector()
{
    return ($_SESSION["tipo"] ?? "") === "lector";
}

// Para las páginas privadas del lector: si no hay sesión de lector, manda al login
function exigir_lector()
{
    if (!es_lector()) {
        header("Location: login.php");
        exit;
    }
}

// Para las páginas del administrador: si no hay sesión de bibliotecario, manda al login
function exigir_bibliotecario()
{
    if (!isset($_SESSION["id_bibliotecario"])) {
        header("Location: login.php");
        exit;
    }
}
