// Cambia entre los apartados del libro desde el submenú lateral o los botones Siguiente / Anterior
const seccionesLibro = document.querySelectorAll('.seccion-libro');
const enlacesSubmenuLibro = document.querySelectorAll('#submenuSeccionesLibro .link-seccion-libro');
const botonesIrSeccion = document.querySelectorAll('.btn-ir-seccion');

function mostrarSeccionLibro(idSeccion) {
    const destino = document.getElementById(idSeccion);
    if (!destino || seccionesLibro.length === 0) {
        return;
    }

    seccionesLibro.forEach(function (sec) {
        if (sec.id === idSeccion) {
            sec.classList.remove('d-none');
        } else {
            sec.classList.add('d-none');
        }
    });

    enlacesSubmenuLibro.forEach(function (enlace) {
        if (enlace.getAttribute('data-seccion') === idSeccion) {
            enlace.classList.add('active');
        } else {
            enlace.classList.remove('active');
        }
    });

    if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', '#' + idSeccion);
    }
}

if (seccionesLibro.length > 0) {
    enlacesSubmenuLibro.forEach(function (enlace) {
        enlace.addEventListener('click', function (e) {
            const idDestino = enlace.getAttribute('data-seccion');
            if (idDestino && document.getElementById(idDestino)) {
                e.preventDefault();
                mostrarSeccionLibro(idDestino);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });
    });

    botonesIrSeccion.forEach(function (boton) {
        boton.addEventListener('click', function () {
            const idDestino = boton.getAttribute('data-destino');
            if (idDestino) {
                mostrarSeccionLibro(idDestino);
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        });
    });

    // Abre automáticamente la sección con error del servidor o la indicada en el hash (#sec-...)
    const campoConErrorServidor = document.querySelector('.seccion-libro .is-invalid');
    const hashInicial = window.location.hash ? window.location.hash.substring(1) : '';

    if (campoConErrorServidor) {
        const seccionError = campoConErrorServidor.closest('.seccion-libro');
        if (seccionError) {
            mostrarSeccionLibro(seccionError.id);
        }
    } else if (hashInicial && document.getElementById(hashInicial)) {
        mostrarSeccionLibro(hashInicial);
    } else {
        mostrarSeccionLibro('sec-identificacion');
    }
}

// Permite agregar y quitar filas dinámicas de autores cuando un libro tiene coautores
const contenedorAutores = document.getElementById('contenedor-autores');
const btnAgregarAutor = document.getElementById('btnAgregarAutor');

if (btnAgregarAutor && contenedorAutores) {
    btnAgregarAutor.addEventListener('click', function () {
        const primerSelect = contenedorAutores.querySelector('.select-autor');
        if (!primerSelect) {
            return;
        }

        const nuevaFila = document.createElement('div');
        nuevaFila.className = 'fila-autor d-flex gap-2 mt-2';

        const nuevoSelect = document.createElement('select');
        nuevoSelect.name = 'autores[]';
        nuevoSelect.className = 'form-select select-autor';
        nuevoSelect.innerHTML = primerSelect.innerHTML;
        nuevoSelect.value = '0';

        const botonQuitar = document.createElement('button');
        botonQuitar.type = 'button';
        botonQuitar.className = 'btn btn-danger-soft btn-quitar-autor';
        botonQuitar.textContent = 'Quitar';

        nuevaFila.appendChild(nuevoSelect);
        nuevaFila.appendChild(botonQuitar);
        contenedorAutores.appendChild(nuevaFila);
    });

    contenedorAutores.addEventListener('click', function (e) {
        const boton = e.target.closest('.btn-quitar-autor');
        if (boton) {
            const fila = boton.closest('.fila-autor');
            if (fila) {
                fila.remove();
            }
        }
    });
}

// Revisa que el ISBN tenga 13 dígitos (iniciando con 978 o 979) o 10 dígitos, con o sin guiones
function obtenerErrorFormatoIsbn(codigo) {
    const texto = codigo.trim().toUpperCase();
    if (texto === '') {
        return 'Ingresa el código ISBN del libro.';
    }

    const sinPrefijo = texto.replace(/^ISBN(?:-1[03])?:?\s*/, '');
    if (sinPrefijo.indexOf('--') !== -1 || !/^[0-9][0-9\- ]*[0-9X]$/.test(sinPrefijo)) {
        return 'Usa solo números y guiones (ej. 9786071234567 o 978-607-12-3456-7).';
    }

    const limpio = sinPrefijo.replace(/[- ]/g, '');
    if (limpio.length === 13) {
        if (!/^[0-9]{13}$/.test(limpio)) {
            return 'La letra X al final solo es válida en códigos ISBN de 10 dígitos.';
        }
        const prefijo = limpio.substring(0, 3);
        if (prefijo !== '978' && prefijo !== '979') {
            return 'El ISBN de 13 dígitos debe iniciar con 978 o 979.';
        }
        return '';
    }

    if (limpio.length === 10) {
        if (!/^[0-9]{9}[0-9X]$/.test(limpio)) {
            return 'En un ISBN de 10 caracteres, los primeros 9 deben ser números.';
        }
        return '';
    }

    return 'Escribiste ' + limpio.length + ' dígitos; el ISBN debe tener 13 dígitos (iniciando con 978/979) o 10 dígitos.';
}

// Verifica en vivo por AJAX que el código ISBN escrito no pertenezca ya a otro libro registrado
const formLibro = document.getElementById('formLibro');
const campoIsbn = document.getElementById('isbn');
let isbnDuplicado = false;
let mensajeIsbnDuplicado = '';
let temporizadorIsbn = null;

function consultarIsbnEnServidor(valorIsbn) {
    if (!formLibro || !campoIsbn) {
        return;
    }

    const urlBase = formLibro.getAttribute('data-url-isbn') || 'libro_agregar.php';
    const separador = urlBase.indexOf('?') !== -1 ? '&' : '?';
    const urlConsulta = urlBase + separador + 'ajax_isbn=1&isbn=' + encodeURIComponent(valorIsbn);

    fetch(urlConsulta)
        .then(function (respuesta) {
            return respuesta.json();
        })
        .then(function (datos) {
            if (campoIsbn.value.trim() !== valorIsbn) {
                return;
            }
            if (datos && datos.duplicado) {
                isbnDuplicado = true;
                mensajeIsbnDuplicado = datos.mensaje || 'Este código ISBN ya está registrado en otro libro.';
                marcarError(campoIsbn, 'feedback-isbn', mensajeIsbnDuplicado);
            } else {
                isbnDuplicado = false;
                mensajeIsbnDuplicado = '';
                campoIsbn.classList.remove('is-invalid');
            }
        })
        .catch(function () {
            // Si falla la conexión momentánea, el servidor validará de nuevo al guardar
        });
}

if (campoIsbn) {
    if (campoIsbn.classList.contains('is-invalid')) {
        const fbInicial = document.getElementById('feedback-isbn');
        if (fbInicial && fbInicial.textContent.trim() !== '') {
            isbnDuplicado = true;
            mensajeIsbnDuplicado = fbInicial.textContent.trim();
        }
    }

    campoIsbn.addEventListener('input', function () {
        const valor = campoIsbn.value.trim();
        isbnDuplicado = false;
        mensajeIsbnDuplicado = '';
        campoIsbn.classList.remove('is-invalid');

        if (temporizadorIsbn) {
            clearTimeout(temporizadorIsbn);
        }

        if (valor !== '' && obtenerErrorFormatoIsbn(valor) === '') {
            temporizadorIsbn = setTimeout(function () {
                consultarIsbnEnServidor(valor);
            }, 300);
        }
    });

    campoIsbn.addEventListener('blur', function () {
        const valor = campoIsbn.value.trim();
        if (valor === '') {
            return;
        }
        const errorFormato = obtenerErrorFormatoIsbn(valor);
        if (errorFormato !== '') {
            marcarError(campoIsbn, 'feedback-isbn', errorFormato);
        } else {
            consultarIsbnEnServidor(valor);
        }
    });
}

// Valida todos los campos del formulario de libro antes de enviarlos y abre la sección con error si falta algo
if (formLibro) {
    formLibro.addEventListener('submit', function (e) {
        let esValido = true;

        const titulo        = document.getElementById('titulo_libro');
        const isbn          = document.getElementById('isbn');
        const categoria     = document.getElementById('id_categoria');
        const editorial     = document.getElementById('id_editorial');
        const idioma        = document.getElementById('id_idioma');
        const paginas       = document.getElementById('paginas');
        const ejemplares    = document.getElementById('ejemplares');
        const selectsAutor  = document.querySelectorAll('.select-autor');
        const feedbackAutor = document.getElementById('feedback-autor');

        const campos = [titulo, isbn, categoria, editorial, idioma, paginas, ejemplares];
        campos.forEach(function (campo) {
            if (campo) {
                campo.classList.remove('is-invalid');
            }
        });
        selectsAutor.forEach(function (sel) {
            sel.classList.remove('is-invalid');
        });
        if (feedbackAutor) {
            feedbackAutor.textContent = '';
        }

        if (titulo.value.trim() === '') {
            marcarError(titulo, 'feedback-titulo', 'Por favor ingresa el título del libro.');
            esValido = false;
        } else if (titulo.value.trim().length < 3) {
            marcarError(titulo, 'feedback-titulo', 'El título debe tener al menos 3 caracteres.');
            esValido = false;
        }

        const mensajeIsbn = obtenerErrorFormatoIsbn(isbn.value);
        if (mensajeIsbn !== '') {
            marcarError(isbn, 'feedback-isbn', mensajeIsbn);
            esValido = false;
        } else if (isbnDuplicado) {
            marcarError(isbn, 'feedback-isbn', mensajeIsbnDuplicado);
            esValido = false;
        }

        const autoresElegidos = [];
        let faltaAutor = false;
        let autorRepetido = false;

        selectsAutor.forEach(function (sel) {
            if (sel.value === '0' || sel.value === '') {
                sel.classList.add('is-invalid');
                faltaAutor = true;
            } else if (autoresElegidos.indexOf(sel.value) !== -1) {
                sel.classList.add('is-invalid');
                autorRepetido = true;
            } else {
                autoresElegidos.push(sel.value);
            }
        });

        if (faltaAutor) {
            if (feedbackAutor) {
                feedbackAutor.textContent = 'Selecciona el autor en cada fila agregada o quita las filas vacías.';
            }
            esValido = false;
        } else if (autorRepetido) {
            if (feedbackAutor) {
                feedbackAutor.textContent = 'No selecciones el mismo autor dos veces en el mismo libro.';
            }
            esValido = false;
        }

        if (categoria.value === '0' || categoria.value === '') {
            marcarError(categoria, 'feedback-categoria', 'Selecciona una categoría.');
            esValido = false;
        }

        if (editorial.value === '0' || editorial.value === '') {
            marcarError(editorial, 'feedback-editorial', 'Selecciona una editorial.');
            esValido = false;
        }

        if (idioma.value === '0' || idioma.value === '') {
            marcarError(idioma, 'feedback-idioma', 'Selecciona un idioma.');
            esValido = false;
        }

        if (paginas && paginas.value.trim() !== '') {
            const valPaginas = parseInt(paginas.value, 10);
            if (isNaN(valPaginas) || valPaginas <= 0) {
                marcarError(paginas, 'feedback-paginas', 'El número de páginas debe ser mayor a 0.');
                esValido = false;
            }
        }

        if (ejemplares) {
            const valEjemplares = parseInt(ejemplares.value, 10);
            if (ejemplares.value.trim() === '' || isNaN(valEjemplares) || valEjemplares < 0) {
                marcarError(ejemplares, 'feedback-ejemplares', 'Ingresa una cantidad de ejemplares mayor o igual a 0.');
                esValido = false;
            }
        }

        if (!esValido) {
            e.preventDefault();
            const primerInvalido = formLibro.querySelector('.is-invalid');
            if (primerInvalido) {
                const seccionPadre = primerInvalido.closest('.seccion-libro');
                if (seccionPadre) {
                    mostrarSeccionLibro(seccionPadre.id);
                }
                primerInvalido.focus();
            }
        }
    });
}

// Marca un campo en rojo con su mensaje descriptivo usando las clases de Bootstrap
function marcarError(input, idFeedback, mensaje) {
    input.classList.add('is-invalid');
    const contenedor = document.getElementById(idFeedback);
    if (contenedor) {
        contenedor.textContent = mensaje;
    }
}

// Actualiza el contador de caracteres de la sinopsis mientras escribe el bibliotecario
const campoSinopsis = document.getElementById('sinopsis');
const contadorSinopsis = document.getElementById('contador-sinopsis');
if (campoSinopsis && contadorSinopsis) {
    contadorSinopsis.textContent = campoSinopsis.value.length + ' / 1,000 caracteres';
    campoSinopsis.addEventListener('input', function () {
        contadorSinopsis.textContent = campoSinopsis.value.length + ' / 1,000 caracteres';
    });
}