<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Acceso al Sistema</title>
    
    <link rel="stylesheet" href="css/estilos_index.css?v=<?php echo time(); ?>">
</head>
<body>

    <header>
        <div class="logo-text">Camara IA Rasberry PI</div>
    </header>

    <main class="login-container">
        <div class="login-card">
            <h2>Iniciar Sesión</h2>
            
            <form id="loginForm">
                <div class="form-group">
                    <label>Usuario</label>
                    <input type="text" id="username" placeholder="Tu usuario" required>
                </div>
                <div class="form-group">
                    <label>Contraseña</label>
                    <input type="password" id="password" placeholder="Tu contraseña" required>
                </div>
                <button type="submit" class="btn-login" id="btnLogin">Entrar</button>
            </form>

            <div class="register-container">
                <p>¿No tienes cuenta?</p>
                <button type="button" id="openModalBtn" class="btn-register">Regístrate aquí</button>
            </div>
        </div>
    </main>

    <div id="userModal" class="modal-overlay" style="display: none;">
        <div class="modal-content">
            <span class="close-modal" id="closeModal">&times;</span>
            
            <section class="form-card">
                <h2 style="border:none; color: #333;">Nuevo Registro</h2>
                
                <form id="registerForm">
                    <div class="form-group">
                        <label>Correo Electrónico</label>
                        <input type="email" id="regEmail" required placeholder="ejemplo@correo.com">
                    </div>
                    <div class="form-group">
                        <label>Nombre de Usuario</label>
                        <input type="text" id="regUser" required placeholder="Elige un nombre">
                    </div>
                    <div class="form-group">
                        <label>Contraseña</label>
                        <input type="password" id="regPass" required placeholder="Crea una contraseña">
                    </div>
                    
                    <input type="hidden" id="regRole" value="Visitante">
                    
                    <div style="display: flex; gap: 10px; margin-top: 20px;">
                        <button type="submit" class="btn-login" style="flex:1;">Guardar</button>
                        <button type="button" id="btnReset" class="btn-register" style="flex:1;">Limpiar</button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <script src="js/login_script.js?v=<?php echo time(); ?>"></script>
</body>
</html>