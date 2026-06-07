async function hashPassword(p) {
    const en = new TextEncoder().encode(p);
    const hash = await crypto.subtle.digest('SHA-256', en);
    return Array.from(new Uint8Array(hash)).map(b => b.toString(16).padStart(2, '0')).join('');
}

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('userModal');
    const openBtn = document.getElementById('openModalBtn');
    const closeBtn = document.getElementById('closeModal');
    const resetBtn = document.getElementById('btnReset');

    // --- CONTROL DEL MODAL ---
    openBtn.onclick = () => modal.style.display = 'flex';
    closeBtn.onclick = () => modal.style.display = 'none';
    
    window.onclick = (e) => {
        if (e.target == modal) modal.style.display = 'none';
    };

    resetBtn.onclick = () => document.getElementById('registerForm').reset();

    // --- PROCESO DE LOGIN ---
    document.getElementById('loginForm').onsubmit = async (e) => {
        e.preventDefault();
        const btn = document.getElementById('btnLogin');
        btn.disabled = true;
        btn.innerHTML = "Cargando...";

        const hashed = await hashPassword(document.getElementById('password').value);
        const fd = new FormData();
        fd.append('username', document.getElementById('username').value);
        fd.append('password', hashed);

        try {
            const res = await fetch('validar_login.php', { method: 'POST', body: fd });
            const data = await res.json();
            if(data.status === "success") {
                // Redirección según rol. 
                // Se usa toLowerCase() para evitar errores si en la DB dice 'Visitante' o 'visitante'
                if (data.role.toLowerCase() === 'visitante') {
                    window.location.href = 'detecciones.php';
                } else {
                    window.location.href = 'agregarUsuarios.php';
                }
            } else {
                alert(data.message);
                btn.disabled = false;
                btn.innerHTML = "Entrar";
            }
        } catch (error) {
            alert("Error de conexión");
            btn.disabled = false;
            btn.innerHTML = "Entrar";
        }
    };

    // --- PROCESO DE REGISTRO ---
    document.getElementById('registerForm').onsubmit = async (e) => {
        e.preventDefault();
        const hashed = await hashPassword(document.getElementById('regPass').value);
        
        const fd = new FormData();
        fd.append('email', document.getElementById('regEmail').value);
        fd.append('username', document.getElementById('regUser').value);
        fd.append('password', hashed);
        fd.append('role', document.getElementById('regRole').value);

        try {
            const res = await fetch('registrar_visitante.php', { method: 'POST', body: fd });
            const data = await res.json();
            alert(data.message);
            if(data.status === "success") {
                modal.style.display = 'none';
                document.getElementById('registerForm').reset();
            }
        } catch (error) {
            alert("Error al procesar el registro");
        }
    };
});