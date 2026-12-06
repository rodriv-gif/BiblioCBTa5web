<?php
// Encabezado del lector con enlaces directos a Mi cuenta, Catálogo, Préstamos, Reservas, Adeudos y Ayuda
$pagina_activa  = $pagina_activa ?? "";
$archivo_actual = basename($_SERVER["PHP_SELF"] ?? "");
$item_activo    = $archivo_actual !== "" ? $archivo_actual : $pagina_activa;

if ($item_activo === "detalle_libro.php") {
    $item_activo = "catalogo.php";
}

$menu = [
    "mi_cuenta.php"     => "Mi cuenta",
    "catalogo.php"      => "Catálogo",
    "mis_prestamos.php" => "Préstamos",
    "mis_reservas.php"  => "Reservas",
    "mis_adeudos.php"   => "Adeudos",
    "ayuda.php"         => "Ayuda",
];
$nombre_lector = htmlspecialchars($_SESSION["nombre"] ?? "Lector");

// Número rojo de la campana y etiqueta Alumno / Trabajador
require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/consultas_lector.php";
require_once __DIR__ . "/consultas_inicio.php";
$es_lector_ahora = ($_SESSION["tipo"] ?? "") === "lector";
$avisos_nuevos   = $es_lector_ahora ? contar_avisos_nuevos($conexion) : 0;
$tipo_lector     = $es_lector_ahora ? tipo_de_lector() : "Invitado";
?>
<header class="site-header d-flex align-items-center">
    <nav class="navbar navbar-expand-lg w-100 py-2 py-lg-0">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2 m-0" href="mi_cuenta.php">
                <img src="<?= htmlspecialchars(logo_biblioteca($conexion)) ?>" alt="Logotipo del CBTa No. 5" class="brand-logo" />
                <span>
                    <span class="brand-name d-block">Biblioteca Escolar</span>
                    <span class="brand-sub d-block">CBTa No. 5 · Huejutla, Hgo.</span>
                </span>
            </a>

            <button class="navbar-toggler border-light" type="button" data-bs-toggle="collapse" data-bs-target="#mainMenu" aria-controls="mainMenu" aria-expanded="false" aria-label="Abrir menú">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="mainMenu">
                <ul class="navbar-nav mx-lg-auto mt-3 mt-lg-0 mb-2 mb-lg-0 gap-lg-1">
                    <?php foreach ($menu as $archivo => $texto): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $archivo === $item_activo ? "active" : "" ?>" href="<?= $archivo ?>"><?= $texto ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="header-user-actions d-flex align-items-center flex-wrap gap-3 text-white">
                    <a href="mis_avisos.php" class="position-relative text-white" aria-label="<?= $avisos_nuevos ?> avisos nuevos">
                        <svg class="icon bell-icon"><use href="#i-bell" /></svg>
                        <?php if ($avisos_nuevos > 0): ?>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger bell-badge"><?= $avisos_nuevos ?></span>
                        <?php endif; ?>
                    </a>
                    <span class="d-flex align-items-center gap-2">
                        <svg class="icon"><use href="#i-user" /></svg> <?= $nombre_lector ?>
                    </span>
                    <span class="tag tag-ok"><?= $tipo_lector ?></span>
                    <a href="logout.php" class="btn btn-brand-outline ms-auto ms-lg-0">
                        <svg class="icon"><use href="#i-log-out" /></svg> Cerrar sesión
                    </a>
                </div>
            </div>
        </div>
    </nav>
</header>