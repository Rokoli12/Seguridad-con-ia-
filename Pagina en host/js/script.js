/**
 * JS PARA GESTIÓN DE USUARIOS (Vigilancia IA)
 * -------------------------------------------
 */

// 1. Función para encriptar la contraseña en el cliente (SHA-256)
// Esto asegura que la contraseña viaje cifrada desde que sale del navegador
async function hashPassword(password) {
    const encoder = new TextEncoder();
    const data = encoder.encode(password);
    const hashBuffer = await crypto.subtle.digest('SHA-256', data);
    const hashArray = Array.from(new Uint8Array(hashBuffer));
    return hashArray.map(b => b.toString(16).padStart(2, '0')).join('');
}

// 2. Control del Modal (Abrir y Cerrar)
const modal = document.getElementById('userModal');
const openBtn = document.getElementById('openModalBtn');
const closeBtn = document.querySelector('.close-modal');
const userForm = document.getElementById('userForm');

// Abrir modal agregando la clase 'active' definida en tu CSS
if (openBtn) {
    openBtn.onclick = () => modal.classList.add('active');
}

// Cerrar modal y limpiar el formulario
if (closeBtn) {
    closeBtn.onclick = () => { 
        modal.classList.remove('active'); 
        userForm.reset(); 
    };
}

// Cerrar si hacen clic fuera del cuadro blanco (en el overlay)
window.onclick = (event) => {
    if (event.target == modal) {
        modal.classList.remove('active');
    }
};

// 3. Función para cambiar estado (Activar/Desactivar)
async function toggleEstado(id, estadoActual) {
    const nuevoEstado = (estadoActual === 1) ? 0 : 1;
    const formData = new FormData();
    formData.append('id', id);
    formData.append('estado', nuevoEstado);

    try {
        const response = await fetch('actualizar_estado.php', { method: 'POST', body: formData });
        const result = await response.json();
        if (result.status === "success") {
            location.reload(); // Recargamos para ver el cambio de color en el badge
        }
    } catch (error) { 
        console.error("Error al actualizar el estado"); 
    }
}

/**
 * 4. NUEVA FUNCIÓN: Eliminar Usuario Permanentemente
 * -------------------------------------------------
 */
async function eliminarUsuario(id, nombre) {
    // Pedimos confirmación al administrador
    if (confirm(`¿Estás totalmente seguro de eliminar a "${nombre}"? Esta acción no se puede deshacer.`)) {
        
        const formData = new FormData();
        formData.append('id', id);

        try {
            // Enviamos la petición al nuevo archivo PHP de eliminación
            const response = await fetch('eliminar_usuario.php', { 
                method: 'POST', 
                body: formData 
            });
            const result = await response.json();

            if (result.status === "success") {
                alert("Usuario eliminado con éxito.");
                location.reload(); 
            } else {
                alert("Error: " + result.message);
            }
        } catch (error) {
            console.error("Error en la conexión al eliminar:", error);
            alert("Hubo un problema al conectar con el servidor.");
        }
    }
}

// 5. Registro de nuevo usuario con Fetch y SHA-256
if (userForm) {
    userForm.addEventListener('submit', async (e) => {
        e.preventDefault();

        const emailInput = document.getElementById('email').value;
        const passInput = document.getElementById('password').value;
        const nameInput = document.getElementById('username').value;
        const roleInput = document.getElementById('role').value;

        // Encriptamos la contraseña antes de enviarla
        const hashedPass = await hashPassword(passInput);

        const formData = new FormData();
        formData.append('email', emailInput);
        formData.append('password', hashedPass); // Enviamos el hash, no el texto plano
        formData.append('nombre', nameInput);
        formData.append('rol', roleInput);

        try {
            const response = await fetch('registrar.php', { method: 'POST', body: formData });
            const result = await response.json();
            
            if (result.status === "success") {
                alert(result.message);
                location.reload(); 
            } else {
                alert("Error: " + result.message);
            }
        } catch (error) {
            console.error("Error en la conexión:", error);
        }
    });
}

// 6. Buscador en tiempo real (Email o Nombre)
const searchInput = document.getElementById('searchInput');
if (searchInput) {
    searchInput.addEventListener('keyup', (e) => {
        const filter = e.target.value.toLowerCase();
        const rows = document.querySelectorAll('table tbody tr');
        
        rows.forEach(row => {
            // Buscamos coincidencia en cualquier parte de la fila
            const text = row.innerText.toLowerCase();
            row.style.display = text.includes(filter) ? "" : "none";
        });
    });
}