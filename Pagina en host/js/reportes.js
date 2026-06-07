document.addEventListener('DOMContentLoaded', () => {
    const btnActualizar = document.querySelector('.btn-actualizar');
    let chartT, chartH;

    async function cargarGraficas() {
        const inicio = document.getElementById('fechaInicio').value;
        const fin = document.getElementById('fechaFin').value;
        const camara = document.getElementById('filtroCamara').value;

        const url = `obtener_datos_graficas.php?inicio=${inicio}&fin=${fin}&camara=${encodeURIComponent(camara)}`;
        console.log("Cargando datos desde:", url); // Para debug

        try {
            const response = await fetch(url);
            const data = await response.json();

            // Gráfica de Pastel (Tipos)
            const etiquetasTipos = data.tipos.map(item => item.nombre_tipo.replace(/_/g, ' ').toUpperCase());
            const valoresTipos = data.tipos.map(item => parseInt(item.total));

            if (chartT) chartT.destroy();
            chartT = new Chart(document.getElementById('chartTipos'), {
                type: 'pie',
                data: {
                    labels: etiquetasTipos,
                    datasets: [{
                        data: valoresTipos,
                        backgroundColor: ['#6f42c1', '#007bff', '#28a745', '#ffc107', '#dc3545', '#17a2b8', '#343a40']
                    }]
                },
                options: { 
                    responsive: true, 
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom' } }
                }
            });

            // Gráfica de Líneas (Horas)
            const valoresHoras = new Array(24).fill(0);
            data.horas.forEach(item => { valoresHoras[item.hora] = parseInt(item.total); });

            if (chartH) chartH.destroy();
            chartH = new Chart(document.getElementById('chartHoras'), {
                type: 'line',
                data: {
                    labels: Array.from({length: 24}, (_, i) => `${i}:00`),
                    datasets: [{
                        label: 'Cantidad Detectada',
                        data: valoresHoras,
                        borderColor: '#6f42c1',
                        backgroundColor: 'rgba(111, 66, 193, 0.1)',
                        fill: true,
                        tension: 0.3
                    }]
                },
                options: { responsive: true, maintainAspectRatio: false }
            });

        } catch (error) { console.error('Error al cargar gráficas:', error); }
    }

    btnActualizar.addEventListener('click', (e) => {
        e.preventDefault();
        cargarGraficas();
    });

    cargarGraficas(); 
});