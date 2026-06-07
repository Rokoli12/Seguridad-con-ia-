document.addEventListener('DOMContentLoaded', () => {
    const filtroFecha = document.getElementById('filtroFecha');
    const filtroHora = document.getElementById('filtroHora');
    const filtroCamara = document.getElementById('filtroCamara');
    const filtroTipo = document.getElementById('filtroTipo');
    const btnLimpiar = document.getElementById('btnLimpiar');

    // 1. Mantener los valores visuales en los inputs después de recargar la página
    const urlParams = new URLSearchParams(window.location.search);
    if (filtroFecha) filtroFecha.value = urlParams.get('fecha') || '';
    if (filtroHora) filtroHora.value = urlParams.get('hora') || '';
    if (filtroCamara) filtroCamara.value = urlParams.get('camara') || '';
    if (filtroTipo) filtroTipo.value = urlParams.get('tipo') || '';

    // 2. Función que envía la petición al servidor (PHP)
    function aplicarFiltrosServidor() {
        const valFecha = filtroFecha ? filtroFecha.value : ''; 
        const valHora = filtroHora ? filtroHora.value : ''; 
        const valCamara = filtroCamara ? filtroCamara.value.trim() : '';
        const valTipo = filtroTipo ? filtroTipo.value : '';
        
        const params = new URLSearchParams();
        
        if (valFecha) params.set('fecha', valFecha);
        if (valHora) params.set('hora', valHora);
        if (valCamara) params.set('camara', valCamara);
        if (valTipo) params.set('tipo', valTipo);
        
        // Al aplicar un filtro, siempre regresamos a la página 1 de resultados
        params.set('pagina', 1);

        // Recargamos la página pasando los parámetros por la URL
        window.location.href = window.location.pathname + '?' + params.toString();
    }

    // 3. Eventos para detonar la búsqueda
    // Utilizamos 'change' para no recargar la página mientras sigues escribiendo
    if (filtroFecha) filtroFecha.addEventListener('change', aplicarFiltrosServidor);
    if (filtroHora) filtroHora.addEventListener('change', aplicarFiltrosServidor);
    if (filtroTipo) filtroTipo.addEventListener('change', aplicarFiltrosServidor);
    
    // Para la cámara, buscamos cuando se quita el foco ('change') o al presionar Enter
    if (filtroCamara) {
        filtroCamara.addEventListener('change', aplicarFiltrosServidor);
        filtroCamara.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                aplicarFiltrosServidor();
            }
        });
    }

    // 4. Limpiar filtros redirigiendo a la versión base de la URL
    if (btnLimpiar) {
        btnLimpiar.addEventListener('click', () => {
            window.location.href = window.location.pathname;
        });
    }
});