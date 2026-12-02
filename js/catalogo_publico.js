// Búsqueda en vivo del catálogo público: al escribir se actualizan los libros sin recargar la página
const searchForm = document.getElementById("searchForm");
const searchInput = document.getElementById("searchInput");
const categorySelect = document.getElementById("categorySelect");
const results = document.getElementById("catalogResults");

let timer;
let lastRequest = 0;

// Dirección de la búsqueda con lo que hay escrito en el formulario
function searchUrl(page) {
    const params = new URLSearchParams({
        q: searchInput.value.trim(),
        categoria: categorySelect.value,
        p: page,
    });

    return "catalogo_publico.php?" + params.toString();
}

// Pide los resultados y los cambia; si llegan respuestas viejas, solo vale la última
function loadResults(url) {
    const requestId = ++lastRequest;

    fetch(url + "&ajax=1")
        .then(function (response) {
            return response.text();
        })
        .then(function (html) {
            if (requestId === lastRequest) {
                results.innerHTML = html;
            }
        });

    history.replaceState(null, "", url);
}

// Al escribir, espera un momento a que el lector termine la letra y busca
searchInput.addEventListener("input", function () {
    clearTimeout(timer);
    timer = setTimeout(function () {
        loadResults(searchUrl(1));
    }, 250);
});

categorySelect.addEventListener("change", function () {
    loadResults(searchUrl(1));
});

searchForm.addEventListener("submit", function (event) {
    event.preventDefault();
    loadResults(searchUrl(1));
});

// Los números de página también cargan sin recargar
results.addEventListener("click", function (event) {
    const link = event.target.closest(".page-link");

    if (link && !link.closest(".disabled")) {
        event.preventDefault();
        loadResults(link.getAttribute("href"));
    }
});
