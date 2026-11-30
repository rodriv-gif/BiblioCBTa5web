// Ventana de ayuda: si se abre con "Editar" se llena con el tema, si no queda vacía para agregar
const helpModal = document.getElementById("helpModal");

helpModal.addEventListener("show.bs.modal", function (event) {
    const boton = event.relatedTarget;
    const editando = boton.dataset.id !== undefined;

    document.getElementById("helpModalTitle").textContent = editando ? "Editar tema" : "Agregar tema";
    document.getElementById("helpAction").value = editando ? "editar" : "alta";
    document.getElementById("helpId").value = editando ? boton.dataset.id : "";
    document.getElementById("pregunta").value = editando ? boton.dataset.question : "";
    document.getElementById("respuesta").value = editando ? boton.dataset.answer : "";
    document.getElementById("orden").value = editando ? boton.dataset.order : "";
});

// "Leer más" cambia a "Leer menos" cuando la respuesta está abierta
document.querySelectorAll("[data-bs-toggle='collapse']").forEach(function (enlace) {
    const respuesta = document.querySelector(enlace.getAttribute("href"));

    respuesta.addEventListener("show.bs.collapse", function () {
        enlace.textContent = "Leer menos";
    });
    respuesta.addEventListener("hide.bs.collapse", function () {
        enlace.textContent = "Leer más";
    });
});
