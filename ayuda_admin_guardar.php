<?php
require "includes/sesion.php";
exigir_bibliotecario();
require "config/conexion.php"; // aquí viene la conexión $conexion
require "includes/consultas_ayuda.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accion = $_POST["accion"] ?? "";
    $id_ayuda = (int) ($_POST["id_ayuda"] ?? 0);
    $pregunta = trim($_POST["pregunta"] ?? "");
    $respuesta = trim($_POST["respuesta"] ?? "");
    $orden = trim($_POST["orden"] ?? "") === "" ? null : (int) $_POST["orden"];

    if (!csrf_valido()) {
        flash_poner("error", "El formulario venció. Intenta de nuevo.");
    } elseif ($accion === "baja") {
        if (borrar_tema_ayuda($conexion, $id_ayuda)) {
            flash_poner("ok", "El tema se eliminó.");
        } else {
            flash_poner("error", "No se pudo eliminar el tema.");
        }
    } elseif ($accion === "alta" || $accion === "editar") {
        if ($pregunta === "" || $respuesta === "") {
            flash_poner("error", "Escribe la pregunta y la respuesta.");
        } elseif (mb_strlen($pregunta) > AYUDA_MAX_PREGUNTA || mb_strlen($respuesta) > AYUDA_MAX_RESPUESTA) {
            flash_poner("error", "El texto es demasiado largo.");
        } elseif ($accion === "alta") {
            if (agregar_tema_ayuda($conexion, $pregunta, $respuesta, $orden, $_SESSION["id_bibliotecario"] ?? null)) {
                flash_poner("ok", "El tema se agregó a la ayuda.");
            } else {
                flash_poner("error", "No se pudo guardar el tema. Intenta más tarde.");
            }
        } else {
            if (editar_tema_ayuda($conexion, $id_ayuda, $pregunta, $respuesta, $orden)) {
                flash_poner("ok", "El tema se actualizó.");
            } else {
                flash_poner("error", "No se pudo actualizar el tema. Intenta más tarde.");
            }
        }
    }
}

// Se regresa a la página para que al recargar no se repita el envío
header("Location: ayuda_admin.php");
exit();
