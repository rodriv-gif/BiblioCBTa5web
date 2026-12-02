<?php
// Datos de la tarjeta "Hoy en la biblioteca" de la página de inicio (sitio público).
// Usa los ayudantes de includes/bd.php (MySQLi procedimental con la conexión $conexion).
require_once __DIR__ . "/bd.php";

// Datos de la biblioteca (inicio y pie de página)
function datos_biblioteca($conexion)
{
    return consultar_una($conexion, "SELECT nombre_biblioteca, lema, direccion, telefono, correo FROM tblbiblioteca ORDER BY id_biblioteca LIMIT 1");
}

// Dirección del logo que el bibliotecario sube en Datos de la biblioteca (tblbiblioteca.logo).
// Si no hay logo o la ruta no sirve, devuelve el logo blanco que viene con el sitio.
function logo_biblioteca($conexion)
{
    static $logo = null;

    if ($logo !== null) {
        return $logo;
    }

    $logo = "./img/logo-cbta5-blanco.png";
    $ruta = trim((string) consultar_valor($conexion, "SELECT logo FROM tblbiblioteca ORDER BY id_biblioteca LIMIT 1", [], false));
    $ruta = ltrim(str_replace("\\", "/", $ruta), "/");

    if ($ruta !== "" && strpos($ruta, "..") === false) {
        $archivo = __DIR__ . "/../" . $ruta;

        // El número al final evita que el navegador muestre el logo anterior
        if (is_file($archivo)) {
            $logo = "./" . $ruta . "?v=" . filemtime($archivo);
        }
    }

    return $logo;
}

// Devuelve las claves de tblconfiguracion como arreglo: $config["multa_por_dia"]
function configuracion_biblioteca($conexion)
{
    $config = [];

    foreach (consultar($conexion, "SELECT clave, valor FROM tblconfiguracion") as $fila) {
        $config[$fila["clave"]] = $fila["valor"];
    }

    return $config;
}

// Servicios (3) y pasos de "Cómo reservar" (4) guardados en Contenido del inicio
function contenido_inicio($conexion)
{
    $config = configuracion_biblioteca($conexion);
    $contenido = ["servicios" => [], "pasos" => []];

    for ($i = 1; $i <= 3; $i++) {
        if (!empty($config["servicio_{$i}_titulo"])) {
            $contenido["servicios"][] = [
                "titulo" => $config["servicio_{$i}_titulo"],
                "descripcion" => $config["servicio_{$i}_descripcion"] ?? ""
            ];
        }
    }

    for ($i = 1; $i <= 4; $i++) {
        if (!empty($config["paso_{$i}_titulo"])) {
            $contenido["pasos"][] = [
                "titulo" => $config["paso_{$i}_titulo"],
                "descripcion" => $config["paso_{$i}_descripcion"] ?? ""
            ];
        }
    }

    return $contenido;
}

// Horario de hoy (dia_semana: 1 = lunes ... 7 = domingo)
function horario_hoy($conexion)
{
    return consultar_una($conexion, "SELECT hora_apertura, hora_cierre, cerrado FROM tblhorarios_biblioteca WHERE dia_semana = ?", [(int) date("N")]);
}

// Cierre que está en curso o el próximo que viene (periodo vacacional)
function cierre_proximo($conexion)
{
    return consultar_una($conexion, "SELECT fecha_inicio, fecha_fin, nota FROM tblcierres_biblioteca WHERE fecha_fin >= ? ORDER BY fecha_inicio LIMIT 1", [date("Y-m-d")]);
}

// Abierta = no hay cierre hoy, hoy no es día cerrado y la hora está dentro del horario
function biblioteca_abierta($horario, $cierre)
{
    $hoy = date("Y-m-d");

    if ($cierre && $hoy >= $cierre["fecha_inicio"] && $hoy <= $cierre["fecha_fin"]) {
        return false;
    }

    if (!$horario || $horario["cerrado"] == 1) {
        return false;
    }

    $hora = date("H:i:s");

    return $hora >= $horario["hora_apertura"] && $hora < $horario["hora_cierre"];
}

// Texto del horario de hoy; vacío si no hay horario registrado
function texto_horario($horario)
{
    if (!$horario) {
        return "";
    }

    if ($horario["cerrado"] == 1) {
        return "Hoy no hay servicio";
    }

    return "Hoy, " . date("G:i", strtotime($horario["hora_apertura"])) . " a " . date("G:i", strtotime($horario["hora_cierre"]));
}

// Texto del periodo de cierre: "Vacaciones de invierno: del 22/12/2026 al 05/01/2027"
function texto_cierre($cierre)
{
    if (!$cierre) {
        return "";
    }

    return $cierre["nota"] . ": del " . date("d/m/Y", strtotime($cierre["fecha_inicio"])) . " al " . date("d/m/Y", strtotime($cierre["fecha_fin"]));
}
