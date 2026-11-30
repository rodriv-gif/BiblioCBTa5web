// Actualiza la tabla del inventario en tiempo real conforme escribe el bibliotecario
const formInventario = document.getElementById('formInventario');
const buscadorInventario = document.getElementById('buscadorInventario');
const categoriaInventario = document.getElementById('categoriaInventario');
const btnLimpiarInventario = document.getElementById('btnLimpiarInventario');
const resultadosInventario = document.getElementById('resultadosInventario');
let temporizadorInv = null;

function cargarResultadosInventario(pagina) {
    if (!resultadosInventario) {
        return;
    }

    const texto = buscadorInventario ? buscadorInventario.value.trim() : '';
    const categoria = categoriaInventario ? categoriaInventario.value : '0';
    const numPagina = pagina || 1;

    if (btnLimpiarInventario) {
        if (texto !== '' || categoria !== '0') {
            btnLimpiarInventario.classList.remove('d-none');
        } else {
            btnLimpiarInventario.classList.add('d-none');
        }
    }

    const parametros = new URLSearchParams({
        q: texto,
        categoria: categoria,
        p: numPagina
    });

    window.history.replaceState(null, '', 'inventario_libros.php?' + parametros.toString());

    parametros.set('ajax', '1');
    fetch('inventario_libros.php?' + parametros.toString())
        .then(function (respuesta) {
            return respuesta.text();
        })
        .then(function (html) {
            resultadosInventario.innerHTML = html;
        });
}

if (formInventario) {
    formInventario.addEventListener('submit', function (e) {
        e.preventDefault();
        cargarResultadosInventario(1);
    });
}

if (buscadorInventario) {
    buscadorInventario.addEventListener('input', function () {
        clearTimeout(temporizadorInv);
        temporizadorInv = setTimeout(function () {
            cargarResultadosInventario(1);
        }, 250);
    });
}

if (categoriaInventario) {
    categoriaInventario.addEventListener('change', function () {
        cargarResultadosInventario(1);
    });
}

if (btnLimpiarInventario) {
    btnLimpiarInventario.addEventListener('click', function (e) {
        e.preventDefault();
        if (buscadorInventario) {
            buscadorInventario.value = '';
        }
        if (categoriaInventario) {
            categoriaInventario.value = '0';
        }
        cargarResultadosInventario(1);
    });
}

if (resultadosInventario) {
    resultadosInventario.addEventListener('click', function (e) {
        const enlacePagina = e.target.closest('.page-link');
        if (!enlacePagina) {
            return;
        }
        const itemPadre = enlacePagina.closest('.page-item');
        if (itemPadre && itemPadre.classList.contains('disabled')) {
            e.preventDefault();
            return;
        }
        const paginaDestino = parseInt(enlacePagina.getAttribute('data-page'), 10);
        if (!isNaN(paginaDestino) && paginaDestino > 0) {
            e.preventDefault();
            cargarResultadosInventario(paginaDestino);
        }
    });
}