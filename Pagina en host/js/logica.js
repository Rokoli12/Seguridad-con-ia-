document.getElementById('loginForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    // Aquí es donde en el futuro validaremos con la BD
    const usuario = document.getElementById('usuario').value;
    
    alert('¡Hola ' + usuario + '! Pronto conectaremos esto a la base de datos para validar tu acceso.');
    
    // Simulación de redirección
    // window.location.href = 'dashboard.php';
});