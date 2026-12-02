<?php
// Datos del pie de página desde tblbiblioteca
require_once __DIR__ . "/../config/conexion.php";
require_once __DIR__ . "/consultas_inicio.php";
$pie = datos_biblioteca($conexion);
?>
<footer class="site-footer" id="contacto">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="d-flex align-items-center gap-3">
                    <img src="<?= htmlspecialchars(logo_biblioteca($conexion)) ?>" alt="Logotipo del CBTa No. 5" class="footer-logo" />
                    <div>
                        <p class="footer-brand mb-0"><?= htmlspecialchars($pie["nombre_biblioteca"] ?? "") ?></p>
                        <?php if (!empty($pie["lema"])): ?>
                            <p class="mb-0"><?= htmlspecialchars($pie["lema"]) ?></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-sm-7 col-lg-4">
                <h3>Contacto</h3>
                <ul class="contact-list">
                    <?php if (!empty($pie["direccion"])): ?>
                        <li>
                            <svg class="footer-icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0" />
                                <circle cx="12" cy="10" r="3" />
                            </svg>
                            <span><?= htmlspecialchars($pie["direccion"]) ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if (!empty($pie["correo"])): ?>
                        <li>
                            <svg class="footer-icon" viewBox="0 0 24 24" aria-hidden="true">
                                <rect width="20" height="16" x="2" y="4" rx="2" />
                                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
                            </svg>
                            <span><?= htmlspecialchars($pie["correo"]) ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if (!empty($pie["telefono"])): ?>
                        <li>
                            <svg class="footer-icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
                            </svg>
                            <span><?= htmlspecialchars($pie["telefono"]) ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="col-sm-5 col-lg-3">
                <h3>Información</h3>
                <ul class="footer-links">
                    <li><a href="nosotros.php">Nosotros</a></li>
                    <li><a href="preguntas.php">Preguntas frecuentes</a></li>
                    <li><a href="politicas.php">Políticas y condiciones del servicio bibliotecario</a></li>
                </ul>
            </div>
        </div>

        <div class="footer-bottom">© <?= date("Y") ?> <?= htmlspecialchars($pie["nombre_biblioteca"] ?? "") ?></div>
    </div>
</footer>
