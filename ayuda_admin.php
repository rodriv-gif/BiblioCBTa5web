<?php
require "includes/sesion.php";
exigir_bibliotecario();
require "config/conexion.php"; // aquí viene la conexión $conexion
require "includes/consultas_ayuda.php";
$pagina_activa = "ayuda_admin.php";

$temas = temas_de_ayuda($conexion);
?>
<!doctype html>
<html lang="es">
    <head>
        <meta charset="UTF-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <title>Ayuda del lector - Biblioteca Escolar CBTa No. 5</title>

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
        <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet" />
        <link rel="stylesheet" href="./css/bootstrap.min.css" />
        <link rel="stylesheet" href="./css/estilos.css" />
        <link rel="stylesheet" href="./css/bibliotecario.css" />
        <link rel="stylesheet" href="./css/panel_control.css" />
        <link rel="stylesheet" href="./css/ayuda_admin.css" />
    </head>

    <body>
        <?php include "includes/iconos.php"; ?>
        <?php include "includes/iconos_catalogo.php"; ?>
        <?php include "includes/iconos_extra.php"; ?>

        <div class="admin-layout">
            <?php include "includes/sidebar_bibliotecario.php"; ?>

            <main class="admin-main">
                <div class="admin-content help-wrapper">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                        <div>
                            <h1 class="page-title">Ayuda del lector</h1>
                            <p class="page-subtitle">Agrega, edita o elimina los temas que el lector ve en la pantalla de Ayuda.</p>
                        </div>
                        <button type="button" class="btn btn-brand" data-bs-toggle="modal" data-bs-target="#helpModal">
                            <svg class="icon"><use href="#i-plus" /></svg> Agregar tema
                        </button>
                    </div>

                    <?php include "includes/mensajes.php"; ?>

                    <section class="panel overflow-hidden">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3">
                            <h2 class="h5 fw-semibold section-green-title mb-0">Temas publicados</h2>
                            <span class="text-secondary"><?= plural(count($temas), "tema", "temas") ?></span>
                        </div>

                        <?php if (count($temas) === 0): ?>
                            <p class="text-center text-secondary py-5 mb-0">Todavía no hay temas de ayuda.</p>
                        <?php endif; ?>

                        <?php foreach ($temas as $posicion => $tema): ?>
                            <div class="help-item px-4 py-2 border-top">
                                <div class="d-flex justify-content-between align-items-center gap-3">
                                    <p class="fw-medium mb-0">
                                        <?= $posicion + 1 ?>. <?= e($tema["pregunta"]) ?>
                                        <a class="link-success fw-medium small ms-2" data-bs-toggle="collapse" href="#answer<?= (int) $tema["id_ayuda"] ?>">Leer más</a>
                                    </p>

                                    <div class="d-flex gap-2">
                                        <button
                                            type="button"
                                            class="btn btn-outline-brand btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#helpModal"
                                            data-id="<?= (int) $tema["id_ayuda"] ?>"
                                            data-question="<?= e($tema["pregunta"]) ?>"
                                            data-answer="<?= e($tema["respuesta"]) ?>"
                                            data-order="<?= (int) $tema["orden"] ?>"
                                        >
                                            <svg class="icon"><use href="#i-pencil" /></svg> Editar
                                        </button>

                                        <form action="ayuda_admin_guardar.php" method="post" onsubmit="return confirm('¿Eliminar este tema de la ayuda?');">
                                            <?= csrf_campo() ?>
                                            <input type="hidden" name="accion" value="baja" />
                                            <input type="hidden" name="id_ayuda" value="<?= (int) $tema["id_ayuda"] ?>" />
                                            <button type="submit" class="btn btn-danger-soft btn-sm">
                                                <svg class="icon"><use href="#i-trash" /></svg> Eliminar
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <div id="answer<?= (int) $tema["id_ayuda"] ?>" class="collapse">
                                    <p class="text-secondary small mt-1 mb-1"><?= e($tema["respuesta"]) ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </section>
                </div>
            </main>
        </div>

        <!-- Ventana: Agregar o editar tema -->
        <div class="modal fade" id="helpModal" tabindex="-1" aria-labelledby="helpModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 rounded-4">
                    <form action="ayuda_admin_guardar.php" method="post" class="modal-body p-4">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" id="helpAction" value="alta" />
                        <input type="hidden" name="id_ayuda" id="helpId" value="" />

                        <h2 id="helpModalTitle" class="h4 fw-semibold section-green-title mb-3">Agregar tema</h2>

                        <div class="mb-3">
                            <label for="pregunta" class="form-label fw-medium">Pregunta o título</label>
                            <input
                                type="text"
                                id="pregunta"
                                name="pregunta"
                                class="form-control"
                                maxlength="<?= AYUDA_MAX_PREGUNTA ?>"
                                placeholder="Ejemplo: ¿Cómo reservo un libro?"
                                required
                            />
                        </div>

                        <div class="mb-3">
                            <label for="respuesta" class="form-label fw-medium">Respuesta</label>
                            <textarea
                                id="respuesta"
                                name="respuesta"
                                class="form-control"
                                rows="5"
                                maxlength="<?= AYUDA_MAX_RESPUESTA ?>"
                                placeholder="Escribe la explicación que verá el lector"
                                required
                            ></textarea>
                        </div>

                        <div class="mb-4">
                            <label for="orden" class="form-label fw-medium">Posición en la lista (opcional)</label>
                            <input type="number" id="orden" name="orden" class="form-control" min="1" placeholder="Si lo dejas vacío, va al final" />
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-brand" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" class="btn btn-brand">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script src="./js/bootstrap.bundle.min.js"></script>
        <script src="./js/ayuda_admin.js"></script>
    </body>
</html>
