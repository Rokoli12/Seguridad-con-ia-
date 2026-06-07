import tkinter as tk
from tkinter import ttk, messagebox, filedialog
import serial
import serial.tools.list_ports
import threading
import os
import time
import winsound
from datetime import datetime, timedelta

# Importación de módulos personalizados
import gestor_archivos
import Guardar_en_bd  # <-- CRÍTICO para que funcione la subida automática
import ia_analitica # <-- NUEVO: Módulo de IA No Supervisada

class CentroControlIA:
    def __init__(self, root):
        self.root = root
        self.root.title("Centro de Control IA - Vigilancia Raspberry")
        self.root.geometry("1100x700")
        
        # Aplicar el tema moderno de Windows 11 (sv_ttk)
        import sv_ttk
        sv_ttk.set_theme("dark")
        
        self.root.protocol("WM_DELETE_WINDOW", self.on_closing)
        
        # --- ESTADOS DE CONTROL ---
        self.puerto_actual = "Ninguno"
        self.hilo_serial_vivo = False
        self.stop_event = threading.Event()
        self.ventana_abierta = False

        # 1. Cargar configuración y asegurar archivos
        # Nota: Aquí adentro ya se calculan los tiempos locales y de la nube automáticamente
        self.cargar_estado_del_sistema()
        self.asegurar_archivos_inicio()

        # --- NUEVO: Inicializar modelo de IA ---
        ruta_completa_csv = os.path.join(self.ruta_historial, self.nombre_csv)
        self.ia = ia_analitica.AnalizadorIA(ruta_completa_csv)

        # 2. Variables de tiempo
        self._calcular_proxima_ejecucion()

        # 3. Interfaz
        self.setup_ui()
        
        # 4. Procesos automáticos
        self.root.after(1000, self.refrescar_tabla_buffer)
        self.root.after(1000, self.actualizar_reloj_visual)
        
        # 5. Hilos de ejecución en segundo plano
        threading.Thread(target=self.monitor_puertos_con_alertas, daemon=True).start()
        threading.Thread(target=self.hilo_maestro_backup, daemon=True).start()

    def asegurar_archivos_inicio(self):
        """Mecanismo de Auto-Reparación física para los archivos CSV"""
        ruta_completa = os.path.join(self.ruta_historial, self.nombre_csv)
        ruta_espejo = gestor_archivos.obtener_ruta_espejo(ruta_completa)
        
        # 1. Asegurarnos de que la carpeta contenedora exista
        if not os.path.exists(self.ruta_historial):
            os.makedirs(self.ruta_historial)

        import shutil
        import csv

        # ESCENARIO 1: Se borró el CSV Principal, pero sobrevive el Espejo
        if not os.path.exists(ruta_completa) and os.path.exists(ruta_espejo):
            shutil.copy(ruta_espejo, ruta_completa)
            print(f"[AUTO-REPARACIÓN] Archivo principal '{self.nombre_csv}' restaurado exitosamente desde el espejo.")

        # ESCENARIO 2: Se borró el Espejo, pero sobrevive el Principal
        elif os.path.exists(ruta_completa) and not os.path.exists(ruta_espejo):
            shutil.copy(ruta_completa, ruta_espejo)
            print(f"[AUTO-REPARACIÓN] Archivo espejo restaurado exitosamente desde el principal.")

        # ESCENARIO 3: Ambos archivos existen, pero podrían estar desincronizados
        elif os.path.exists(ruta_completa) and os.path.exists(ruta_espejo):
            size_principal = os.path.getsize(ruta_completa)
            size_espejo = os.path.getsize(ruta_espejo)
            
            # Si el principal es más grande (tiene más registros nuevos), forzamos la actualización del espejo
            if size_principal > size_espejo:
                shutil.copy(ruta_completa, ruta_espejo)
                print(f"[SISTEMA] El archivo espejo estaba desactualizado. Se ha sincronizado con el principal.")
            # Si el espejo es más grande (por alguna razón el principal se corrompió/truncó), lo restauramos
            elif size_espejo > size_principal:
                shutil.copy(ruta_espejo, ruta_completa)
                print(f"[AUTO-REPARACIÓN] Archivo principal truncado. Restaurado desde el espejo.")

        # ESCENARIO 4: Ambos archivos no existen (Creación forzosa en blanco)
        else:
            headers = ["Origen", "Deteccion", "fecha", "hora"]
            with open(ruta_completa, mode='w', newline='', encoding='utf-8') as f:
                csv.writer(f).writerow(headers)
            with open(ruta_espejo, mode='w', newline='', encoding='utf-8') as f:
                csv.writer(f).writerow(headers)
            print(f"[SISTEMA] Nuevos archivos en blanco creados: {self.nombre_csv} y su espejo.")

    def cargar_estado_del_sistema(self):
        """Carga la configuración. Si se borró, busca espejos huérfanos para auto-recuperarse."""
        estado = gestor_archivos.leer_estado_binario()
        
        self.ruta_historial = os.path.abspath("historial")
        self.modo_horario = estado.get("modo", "FIJO")
        self.hora_personalizada = estado.get("hora", "11:00")
        
        # CONFIGURACIÓN PARA LA NUBE
        self.modo_nube = estado.get("modo_nube", "SEMANAL")
        self.hora_nube = estado.get("hora_nube", "23:59")
        nombre_por_defecto = estado.get("nombre_archivo", "detecciones.csv")
        
        # --- LÓGICA DE DETECTIVE (Búsqueda de archivos huérfanos) ---
        # Verificamos si el archivo de configuración realmente existe
        if not os.path.exists(gestor_archivos.ARCHIVO_ESTADO_BIN):
            print("[ALERTA] Archivo de configuración no encontrado. Iniciando modo detective...")
            
            # Buscamos en la carpeta de guardado si hay algún espejo abandonado
            if os.path.exists(self.ruta_historial):
                archivos_en_carpeta = os.listdir(self.ruta_historial)
                # Filtramos para encontrar cualquier archivo que empiece con "espejo_"
                espejos_encontrados = [f for f in archivos_en_carpeta if f.startswith("espejo_") and f.endswith(".csv")]
                
                if espejos_encontrados:
                    # ¡Encontramos un espejo! Le quitamos la palabra 'espejo_' para saber cómo se llamaba el original
                    nombre_recuperado = espejos_encontrados[0].replace("espejo_", "")
                    self.nombre_csv = nombre_recuperado
                    print(f"[AUTO-REPARACIÓN MÁXIMA] Espejo detectado ({espejos_encontrados[0]}). Recuperando nombre: {self.nombre_csv}")
                else:
                    self.nombre_csv = nombre_por_defecto
            else:
                self.nombre_csv = nombre_por_defecto
        else:
            self.nombre_csv = nombre_por_defecto
            
        # Guardamos la configuración reconstruida
        self.guardar_estado_actual()
        self._calcular_proxima_ejecucion_nube() # Calcular el reloj de nube al iniciar
        
    def guardar_estado_actual(self):
        config = {
            "nombre_archivo": self.nombre_csv, 
            "modo": self.modo_horario, 
            "hora": self.hora_personalizada,
            "modo_nube": self.modo_nube,  # Guardar estado nube
            "hora_nube": self.hora_nube    # Guardar hora nube
            }
        gestor_archivos.guardar_estado_binario(config)

    def monitor_puertos_con_alertas(self):
        while not self.stop_event.is_set():
            puertos_objetos = serial.tools.list_ports.comports()
            lista_puertos = [p.device for p in puertos_objetos]
            
            if self.puerto_actual != "Ninguno" and self.puerto_actual not in lista_puertos:
                p_old = self.puerto_actual
                self.puerto_actual = "Ninguno"
                self.hilo_serial_vivo = False
                self.root.after(0, lambda p=p_old: self.log_debug(f"[SISTEMA] Se desconectó: {p}"))
                self.root.after(0, lambda p=p_old: messagebox.showwarning("Conexión Perdida", f"Se desconectó: {p}"))

            if self.puerto_actual == "Ninguno":
                for p in puertos_objetos:
                    if "USB" in p.description or "Serial" in p.description or "ACM" in p.device:
                        self.conectar_a_puerto(p.device)
                        break
            time.sleep(2)

    def conectar_a_puerto(self, puerto):
        self.hilo_serial_vivo = False
        time.sleep(0.5)
        self.puerto_actual = puerto
        self.hilo_serial_vivo = True
        threading.Thread(target=self.hilo_receptor_serial, args=(puerto,), daemon=True).start()
        self.root.after(0, lambda p=puerto: self.log_debug(f"[SISTEMA] Vinculado a: {p}"))
        self.root.after(0, lambda: messagebox.showinfo("Conectado", f"Vinculado a: {puerto}"))

    def pedir_datos_backup(self):
        if self.ventana_abierta: return 
        self.ventana_abierta = True
        
        v = tk.Toplevel(self.root)
        v.title("Configuración de Sistema")
        v.geometry("550x750")
        
        v.protocol("WM_DELETE_WINDOW", lambda: [setattr(self, 'ventana_abierta', False), v.destroy()])

        # --- SECCIÓN PUERTOS ---
        ttk.Label(v, text="PUERTOS SERIALES (Doble clic para conectar)", font=("Segoe UI", 10, "bold")).pack(pady=(15, 5))
        frame_l = ttk.Frame(v)
        frame_l.pack(fill=tk.X, padx=20)
        self.lista_box = tk.Listbox(frame_l, height=5, font=("Consolas", 10), bg="#2d2d2d", fg="white", selectbackground="#0078d4", relief="flat")
        self.lista_box.pack(side=tk.LEFT, fill=tk.BOTH, expand=True)
        self.lista_box.bind("<Double-Button-1>", lambda e: self.conectar_a_puerto(self.lista_box.get(self.lista_box.curselection()).split(" - ")[0]))

        # --- SECCIÓN ARCHIVO ---
        ttk.Label(v, text="NOMBRE DEL REPORTE", font=("Segoe UI", 10, "bold")).pack(pady=(15, 0))
        ent_n = ttk.Entry(v, width=35, justify='center')
        ent_n.insert(0, self.nombre_csv.replace(".csv", ""))
        ent_n.pack(pady=5)

        # --- SECCIÓN TIEMPO LOCAL ---
        ttk.Label(v, text="MIGRACIÓN LOCAL (CSV -> XAMPP)", font=("Segoe UI", 10, "bold")).pack(pady=(20, 5))

        # --- SECCIÓN TIEMPO ---
        ttk.Label(v, text="CONFIGURACIÓN DE TIEMPO", font=("Segoe UI", 10, "bold")).pack(pady=(20, 5))
        m_var = tk.StringVar(value=self.modo_horario)
        
        frame_h = ttk.Frame(v)
        def toggle_h():
            if m_var.get() == "PERSONALIZADO": frame_h.pack(pady=5)
            else: frame_h.pack_forget()

        ttk.Radiobutton(v, text="Automático (11:00 AM / 11:00 PM)", variable=m_var, value="FIJO", command=toggle_h).pack(pady=2)
        ttk.Radiobutton(v, text="Manual (Hora exacta)", variable=m_var, value="PERSONALIZADO", command=toggle_h).pack(pady=2)
        
        cb_h = ttk.Combobox(frame_h, values=[f"{i:02d}" for i in range(24)], width=5, state="readonly")
        cb_m = ttk.Combobox(frame_h, values=[f"{i:02d}" for i in range(60)], width=5, state="readonly")
        h_a, m_a = self.hora_personalizada.split(':')
        cb_h.set(h_a); cb_m.set(m_a)
        cb_h.pack(side=tk.LEFT, padx=2); ttk.Label(frame_h, text=":").pack(side=tk.LEFT); cb_m.pack(side=tk.LEFT, padx=2)
        toggle_h()

        # --- NUEVA SECCIÓN: CONFIGURACIÓN NUBE (HOSTINGER) ---
        ttk.Label(v, text="SINCRONIZACIÓN NUBE (XAMPP -> HOSTINGER)", font=("Segoe UI", 10, "bold")).pack(pady=(25, 5))
        nube_var = tk.StringVar(value=self.modo_nube)
    
        frame_n = ttk.Frame(v)
        def toggle_n():
            if nube_var.get() == "MANUAL": frame_n.pack(pady=5)
            else: frame_n.pack_forget()

        ttk.Radiobutton(v, text="Automático (Periódico Semanal)", variable=nube_var, value="SEMANAL", command=toggle_n).pack(pady=2)
        ttk.Radiobutton(v, text="Manual (Hora exacta para subir)", variable=nube_var, value="MANUAL", command=toggle_n).pack(pady=2)
    
        cb_h_n = ttk.Combobox(frame_n, values=[f"{i:02d}" for i in range(24)], width=5, state="readonly")
        cb_m_n = ttk.Combobox(frame_n, values=[f"{i:02d}" for i in range(60)], width=5, state="readonly")
        hn, mn = self.hora_nube.split(':')
        cb_h_n.set(hn); cb_m_n.set(mn)
        cb_h_n.pack(side=tk.LEFT, padx=2); ttk.Label(frame_n, text=":").pack(side=tk.LEFT); cb_m_n.pack(side=tk.LEFT, padx=2)
        toggle_n()

        def update_list():
            if not v.winfo_exists(): return
            self.lista_box.delete(0, tk.END)
            for p in serial.tools.list_ports.comports():
                tag = " [ACTIVO]" if p.device == self.puerto_actual else ""
                self.lista_box.insert(tk.END, f"{p.device} - {p.description}{tag}")
            v.after(2000, update_list)
        update_list()

        def guardar():
            # 1. Renombrar archivo si cambió
            nuevo_n = f"{ent_n.get().strip() or 'datos'}.csv"
            if nuevo_n != self.nombre_csv:
                gestor_archivos.renombrar_todo_el_sistema(os.path.join(self.ruta_historial, self.nombre_csv), os.path.join(self.ruta_historial, nuevo_n))
                self.nombre_csv = nuevo_n
            
            # 2. Guardar configuración Local
            self.modo_horario = m_var.get()
            self.hora_personalizada = f"{cb_h.get()}:{cb_m.get()}"
            
            # 3. Guardar configuración Nube
            self.modo_nube = nube_var.get()
            self.hora_nube = f"{cb_h_n.get()}:{cb_m_n.get()}"
            
            # 4. Actualizar estado y relojes
            self.guardar_estado_actual()
            self._calcular_proxima_ejecucion()
            self._calcular_proxima_ejecucion_nube()
            self.refrescar_tabla_buffer()
            
            # 5. Cerrar ventana
            setattr(self, 'ventana_abierta', False); 
            v.destroy()
        ttk.Button(v, text="💾 GUARDAR TODO", command=guardar, style="Accent.TButton").pack(pady=30)

    def hilo_receptor_serial(self, puerto):
        self.hilo_serial_vivo = True
        print(f"\n[SISTEMA] Iniciando escucha en el puerto: {puerto}")
        try:
            ser = serial.Serial(puerto, 9600, timeout=1)
            while self.hilo_serial_vivo and self.puerto_actual == puerto:
                if ser.in_waiting > 0:
                    linea = ser.readline().decode('utf-8', errors='ignore').strip()
                    print(f"[RASPBERRY] -> {linea}") 
                    self.root.after(0, lambda l=linea: self.log_debug(l))
                    
                    if "|" in linea:
                        fila = linea.split('|')
                        if len(fila) == 4:
                            # --- CORRECCIÓN DE HORA EN LA PC ---
                            ahora = datetime.now()
                            fila[2] = ahora.strftime('%Y-%m-%d') # Fecha PC
                            fila[3] = ahora.strftime('%H:%M:%S') # Hora PC
                            # -----------------------------------

                            ruta = os.path.join(self.ruta_historial, self.nombre_csv)
                            
                            try:
                                gestor_archivos.escribir_en_csv(ruta, fila)
                                gestor_archivos.gestionar_espejo(ruta, fila)
                                self.root.after(0, lambda f=fila: self.tree_live.insert("", 0, values=f))
                                
                                # --- NUEVO: Evaluación de IA en vivo ---
                                if self.ia.evaluar_en_vivo(fila):
                                    self.root.after(0, lambda f=fila: self.mostrar_alerta_anomalia(f))
                                    
                            except Exception as error_archivo:
                                print(f"[ERROR ARCHIVO] No se pudo guardar: {error_archivo}")
                        else:
                            self.root.after(0, lambda f=fila: self.log_debug(f"[ERROR FORMATO] No tiene 4 partes: {f}"))
                            print(f"[ERROR FORMATO] La línea no tiene 4 partes: {fila}")
            ser.close()
        except Exception as e:
            print(f"\n[ERROR CRÍTICO SERIAL] El hilo de lectura falló: {e}")
            self.hilo_serial_vivo = False

    def setup_ui(self):
        frame_t = ttk.Frame(self.root, padding=15)
        frame_t.pack(fill=tk.X)
        
        # Primero aseguramos que los relojes tengan espacio a la derecha
        # --- RELOJ LOCAL ---
        self.lbl_reloj = ttk.Label(frame_t, text="⏱ --:--:--", font=("Consolas", 14, "bold"))
        self.lbl_reloj.pack(side=tk.RIGHT, padx=15)
        # --- NUEVO: RELOJ NUBE ---
        self.lbl_reloj_nube = ttk.Label(frame_t, text="☁️ --:--:--", font=("Consolas", 14, "bold"))
        self.lbl_reloj_nube.pack(side=tk.RIGHT, padx=15)
        
        # Luego colocamos los botones a la izquierda
        ttk.Label(frame_t, text="VIGILANCIA RASPBERRY", font=("Segoe UI", 16, "bold")).pack(side=tk.LEFT, padx=20)
        ttk.Button(frame_t, text="⚙ CONFIGURAR", command=self.pedir_datos_backup, style="Accent.TButton").pack(side=tk.LEFT, padx=10)
        
        # --- Botón de Reporte IA ---
        ttk.Button(frame_t, text="📄 REPORTE IA", command=self.generar_pdf_ia).pack(side=tk.LEFT, padx=10)
        
        # --- TABLA EN VIVO ---
        self.f_tabla = ttk.LabelFrame(self.root, text=" REGISTROS CSV ", padding=15)
        self.f_tabla.pack(fill=tk.BOTH, expand=True, padx=25, pady=25)
        cols = ("Origen", "Detección", "Fecha", "Hora")
        self.tree_live = ttk.Treeview(self.f_tabla, columns=cols, show="headings")
        for c in cols: self.tree_live.heading(c, text=c); self.tree_live.column(c, anchor=tk.CENTER)
        self.tree_live.pack(fill=tk.BOTH, expand=True)

    def log_debug(self, mensaje):
        # La consola visual fue removida a petición del usuario.
        # Ahora solo se imprime en la terminal oculta por si acaso.
        print(f"[DEBUG {datetime.now().strftime('%H:%M:%S')}] {mensaje}")

    def refrescar_tabla_buffer(self):
        r = os.path.join(self.ruta_historial, self.nombre_csv)
        # Limpiar la tabla antes de recargar
        for i in self.tree_live.get_children(): 
            self.tree_live.delete(i)
        
        # Obtenemos los registros desde gestor_archivos
        registros = gestor_archivos.obtener_todos_los_registros(r)
        
        # Invertimos la lista para que lo más nuevo (el final del CSV) sea lo primero
        for f in registros[::-1]: 
            self.tree_live.insert("", tk.END, values=f)

    def _calcular_proxima_ejecucion(self):
        ahora = datetime.now()
        
        if self.modo_horario == "FIJO":
            # Definimos las dos opciones de hoy: 11 AM y 11 PM
            opcion_am = ahora.replace(hour=11, minute=0, second=0, microsecond=0)
            opcion_pm = ahora.replace(hour=23, minute=0, second=0, microsecond=0)
            
            # Buscamos la más cercana que no haya pasado
            if ahora < opcion_am:
                self.proxima_ejecucion = opcion_am
            elif ahora < opcion_pm:
                self.proxima_ejecucion = opcion_pm
            else:
                # Si ya pasaron ambas, toca a las 11 AM de mañana
                self.proxima_ejecucion = opcion_am + timedelta(days=1)
        else:
            # Modo PERSONALIZADO (Manual)
            h, m = map(int, self.hora_personalizada.split(':'))
            p = ahora.replace(hour=h, minute=m, second=0, microsecond=0)
            if p <= ahora: p += timedelta(days=1)
            self.proxima_ejecucion = p

    def _calcular_proxima_ejecucion_nube(self):
        ahora = datetime.now()
        if self.modo_nube == "SEMANAL":
            # Periodicidad semanal: 7 días a partir de ahora
            self.proxima_ejecucion_nube = ahora + timedelta(days=7)
        else:
            # Modo Manual (Hora exacta diaria)
            h, m = map(int, self.hora_nube.split(':'))
            p = ahora.replace(hour=h, minute=m, second=0, microsecond=0)
            if p <= ahora: p += timedelta(days=1)
            self.proxima_ejecucion_nube = p
        print(f"[NUBE] Próxima sincronización programada: {self.proxima_ejecucion_nube}")

    def hilo_maestro_backup(self):
        while not self.stop_event.is_set():
            ahora = datetime.now()
        
            # Vigilante Local
            if self.proxima_ejecucion and ahora >= self.proxima_ejecucion:
                self._calcular_proxima_ejecucion()
                self.root.after(0, self.ejecutar_migracion_local)
            
            # Vigilante Nube
            if self.proxima_ejecucion_nube and ahora >= self.proxima_ejecucion_nube:
                self._calcular_proxima_ejecucion_nube()
                self.root.after(0, self.ejecutar_sincronizacion_nube)
            
            time.sleep(1)

    def ejecutar_migracion_local(self):
        """Tarea 1: Solo CSV a XAMPP"""
        ruta_csv = os.path.join(self.ruta_historial, self.nombre_csv)
        exito, mensaje = Guardar_en_bd.migrar_vigentes_a_sql(ruta_csv)
        if exito:
            winsound.Beep(1000, 200)
            messagebox.showinfo("Migración Local", mensaje)
            self.refrescar_tabla_buffer()

    def ejecutar_sincronizacion_nube(self):
        """Tarea 2: Solo XAMPP a Hostinger"""
        import mysql.connector, requests, json
        try:
            conexion = mysql.connector.connect(host="localhost", user="root", password="", database="sistemamonitorizacion")
            cursor = conexion.cursor(dictionary=True)
            hace_una_semana = (datetime.now() - timedelta(days=7)).strftime('%Y-%m-%d')
            cursor.execute("SELECT id_deteccion_software, id_tipo, cantidad, CAST(fecha AS CHAR) as fecha, CAST(hora AS CHAR) as hora FROM registros_deteccion WHERE fecha >= %s",          (hace_una_semana,))
            regs = cursor.fetchall()
        
            if regs:
                requests.post("https://orchid-loris-772572.hostingersite.com/api_subida.php", data=json.dumps(regs), headers={'Content-Type': 'application/json'})
                winsound.Beep(1500, 300)
                messagebox.showinfo("Nube", "🌐 Sincronización semanal con Hostinger completada.")
            cursor.close(); conexion.close()
        except Exception as e:
            messagebox.showerror("Error Nube", f"No se pudo subir a Hostinger: {e}")

    def actualizar_reloj_visual(self):
        ahora = datetime.now()
        
        # Actualizar Reloj Local (Amarillo)
        if self.proxima_ejecucion:
            dif_l = self.proxima_ejecucion - ahora
            seg_l = int(dif_l.total_seconds())
            if seg_l > 0:
                h, r = divmod(seg_l, 3600); m, s = divmod(r, 60)
                self.lbl_reloj.config(text=f"⏱ LOCAL: {h:02d}:{m:02d}:{s:02d}")
            else:
                self.lbl_reloj.config(text="⏱ LOCAL: PROCESANDO...")

        # Actualizar Reloj Nube (Azul Claro)
        if self.proxima_ejecucion_nube:
            dif_n = self.proxima_ejecucion_nube - ahora
            seg_n = int(dif_n.total_seconds())
            if seg_n > 0:
                h, r = divmod(seg_n, 3600); m, s = divmod(r, 60)
                # Formato especial si es semanal (puede mostrar días)
                dias = h // 24
                h_res = h % 24
                if dias > 0:
                    self.lbl_reloj_nube.config(text=f"☁️ NUBE: {dias}d {h_res:02d}:{m:02d}")
                else:
                    self.lbl_reloj_nube.config(text=f"☁️ NUBE: {h:02d}:{m:02d}:{s:02d}")
            else:
                self.lbl_reloj_nube.config(text="☁️ NUBE: SUBIENDO...")

        self.root.after(1000, self.actualizar_reloj_visual)

    def mostrar_alerta_anomalia(self, fila):
        v_alerta = tk.Toplevel(self.root)
        v_alerta.title("¡ALERTA DE SEGURIDAD!")
        v_alerta.geometry("450x200")
        v_alerta.configure(bg="#8b0000") # Fondo rojo oscuro
        v_alerta.attributes('-topmost', True) # Siempre al frente
        
        ttk.Label(v_alerta, text="⚠️ ANOMALÍA DETECTADA ⚠️", font=("Segoe UI", 16, "bold"), background="#8b0000", foreground="white").pack(pady=(20, 10))
        ttk.Label(v_alerta, text=f"Detección: {fila[1]}\nHora: {fila[3]}", font=("Segoe UI", 12), background="#8b0000", foreground="white").pack(pady=5)
        
        ttk.Button(v_alerta, text="Entendido", command=v_alerta.destroy).pack(pady=10)
        
        # Sonido de alerta (Beep de Windows)
        winsound.Beep(2000, 1000)

    def generar_pdf_ia(self):
        v_opciones = tk.Toplevel(self.root)
        v_opciones.title("Rango del Reporte")
        v_opciones.geometry("320x220")
        v_opciones.attributes('-topmost', True)
        
        ttk.Label(v_opciones, text="Selecciona el periodo del reporte:", font=("Segoe UI", 11)).pack(pady=15)
        
        opciones = {
            "Esta Semana (7 días)": 7,
            "Este Mes (30 días)": 30,
            "Últimos 6 meses": 180,
            "Último 1 Año": 365,
            "Últimos 5 Años": 1825,
            "Todo el historial": None
        }
        
        combo = ttk.Combobox(v_opciones, values=list(opciones.keys()), state="readonly", font=("Segoe UI", 10), width=25)
        combo.set("Todo el historial")
        combo.pack(pady=10)
        
        def iniciar_generacion():
            seleccion = combo.get()
            dias = opciones.get(seleccion)
            v_opciones.destroy()
            self._mostrar_pantalla_carga_pdf(dias)
            
        ttk.Button(v_opciones, text="✔ Generar Reporte", command=iniciar_generacion, style="Accent.TButton").pack(pady=20)
        
    def _mostrar_pantalla_carga_pdf(self, dias_filtro):
        v_carga = tk.Toplevel(self.root)
        v_carga.title("Procesando...")
        v_carga.geometry("300x120")
        v_carga.attributes('-topmost', True)
        v_carga.protocol("WM_DELETE_WINDOW", lambda: None) # Deshabilita el botón de cerrar
        
        ttk.Label(v_carga, text="🤖 Analizando historial con IA...", font=("Segoe UI", 11)).pack(pady=15)
        barra = ttk.Progressbar(v_carga, mode='indeterminate')
        barra.pack(fill=tk.X, padx=20, pady=5)
        barra.start(15)
        
        def tarea_en_segundo_plano():
            try:
                ruta_pdf = self.ia.generar_reporte_pdf(dias_filtro=dias_filtro)
                # Volvemos al hilo principal para mostrar el mensaje
                self.root.after(0, lambda: self._finalizar_carga_pdf(v_carga, ruta_pdf, None))
            except Exception as e:
                self.root.after(0, lambda: self._finalizar_carga_pdf(v_carga, None, str(e)))
                
        # Lanzamos el cálculo pesado en otro hilo para no congelar la UI
        threading.Thread(target=tarea_en_segundo_plano, daemon=True).start()
        
    def _finalizar_carga_pdf(self, v_carga, ruta_pdf, error):
        v_carga.destroy()
        if error:
            messagebox.showerror("Error PDF", f"Hubo un error al crear el reporte: {error}")
        else:
            messagebox.showinfo("Reporte IA", f"El reporte se ha generado correctamente en:\n\n{ruta_pdf}")
            try:
                os.startfile(ruta_pdf) # Abre el PDF automáticamente
            except:
                pass


    def on_closing(self):
        """Maneja el cierre limpio de la aplicación y los hilos."""
        self.stop_event.set()
        self.hilo_serial_vivo = False
        self.root.destroy()

if __name__ == "__main__":
    root = tk.Tk(); app = CentroControlIA(root); root.mainloop()