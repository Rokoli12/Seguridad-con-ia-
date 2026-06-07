# 🛡️ Sistema de Monitorización y Vigilancia con IA

> Sistema distribuido de vigilancia inteligente basado en Raspberry Pi, visión por computadora (YOLOv8) y análisis de anomalías con Machine Learning no supervisado.

---

## 📋 Tabla de Contenidos

- [Descripción General](#descripción-general)
- [Arquitectura del Sistema](#arquitectura-del-sistema)
- [Características Principales](#características-principales)
- [Estructura del Proyecto](#estructura-del-proyecto)
- [Requisitos del Sistema](#requisitos-del-sistema)
- [Instalación y Configuración](#instalación-y-configuración)
- [Uso](#uso)
- [Base de Datos](#base-de-datos)
- [Panel Web](#panel-web)
- [Módulo de IA Analítica](#módulo-de-ia-analítica)
- [Sistema de Respaldo y Auto-Reparación](#sistema-de-respaldo-y-auto-reparación)
- [Sincronización en la Nube](#sincronización-en-la-nube)

---

## 📖 Descripción General

Este proyecto es un **sistema de vigilancia inteligente de tres capas** que integra:

1. **Raspberry Pi 4B** → Captura de video en tiempo real y detección de objetos con YOLO.
2. **PC con Windows** → Centro de control con interfaz gráfica, almacenamiento CSV y análisis de anomalías con IA.
3. **Servidor Web (Hostinger + XAMPP)** → Dashboard PHP con gráficas, gestión de usuarios y visualización de patrones.

El sistema detecta personas, vehículos, animales y armas blancas, generando alertas en tiempo real cuando el modelo de IA detecta comportamientos inusuales.

---

## 🏗️ Arquitectura del Sistema

```
┌─────────────────────────────────────────────────────────────────┐
│                    ARQUITECTURA DEL SISTEMA                     │
├──────────────────┬──────────────────────┬───────────────────────┤
│  CAPA 1 (Edge)   │   CAPA 2 (Local PC)  │   CAPA 3 (Nube)       │
│                  │                      │                       │
│  Raspberry Pi 4B │  Centro de Control   │  Hostinger (PHP)      │
│  ┌────────────┐  │  ┌────────────────┐  │  ┌─────────────────┐  │
│  │  Cámara    │  │  │  main.py       │  │  │  Dashboard      │  │
│  │  USB/CSI   │  │  │  (Tkinter GUI) │  │  │  Detecciones    │  │
│  └─────┬──────┘  │  └───────┬────────┘  │  │  Gráficas       │  │
│        │         │          │           │  │  Patrones IA    │  │
│  ┌─────▼──────┐  │  ┌───────▼────────┐  │  └──────┬──────────┘  │
│  │  YOLOv8   │  │  │  ia_analitica  │  │         │             │
│  │  (NCNN)   │  │  │  (IsoForest)   │  │         │             │
│  └─────┬──────┘  │  └───────┬────────┘  │         │             │
│        │         │          │           │         │             │
│  Puerto Serial ──┼──────────┘           │         │             │
│  /dev/ttyGS0     │  CSV ─► XAMPP ───────┼─────────┘             │
│                  │  (MariaDB local)     │  (API REST semanal)   │
└──────────────────┴──────────────────────┴───────────────────────┘
```

**Flujo de datos:**
```
Cámara → YOLOv8 (RPi) → Serial USB → PC (CSV) → MariaDB (XAMPP) → Hostinger (Nube)
                                        ↓
                               IA Isolation Forest
                                        ↓
                              Alerta de Anomalía / Reporte PDF
```

---

## ✨ Características Principales

### 🤖 Detección con IA en el Borde (Edge AI)
- Modelo **YOLOv8n optimizado a NCNN** para máximo rendimiento en Raspberry Pi 4B.
- Detección de: `personas`, `carros`, `gatos`, `perros`, `pájaros`, `armas blancas`.
- Sistema de **umbrales de confianza selectivos**: armas blancas (≥15%), otros objetos (≥50%).
- **Lógica de estabilidad**: envía datos solo cuando la detección se confirma 3 ciclos consecutivos (evita falsos positivos por parpadeo).
- Procesamiento eficiente: analiza 1 de cada 3 frames (optimización de velocidad).

### 📊 Centro de Control (PC Windows)
- Interfaz gráfica moderna con **sv_ttk** (tema oscuro estilo Windows 11).
- Visualización en tiempo real de todos los registros del CSV.
- **Dos relojes de cuenta regresiva**: migración local y sincronización a nube.
- Configuración flexible: horarios automáticos (11AM/11PM) o manuales.
- Generación de **reportes PDF de anomalías** con filtro por periodo de tiempo.

### 🧠 Análisis de Anomalías con Machine Learning
- Modelo **Isolation Forest** entrenado con el historial completo.
- Detección en tiempo real al recibir cada dato del puerto serial.
- Alerta visual y sonora inmediata (ventana roja + Beep de Windows).
- **Regla dura crítica**: las armas blancas siempre se marcan como anomalía independientemente del modelo.
- Generación de reglas de asociación tipo Apriori (patrones temporales de detección).

### 🔒 Sistema de Respaldo y Auto-Reparación
- **Archivo espejo CSV** sincronizado en tiempo real.
- 4 escenarios de auto-recuperación automática al iniciar.
- Configuración serializada con `pickle + base64`.
- "Modo Detective": recupera el nombre del archivo desde espejos huérfanos si se pierde la configuración.

### ☁️ Sincronización en la Nube
- Migración **CSV → XAMPP (MariaDB local)**: solo datos del día actual.
- Sincronización **XAMPP → Hostinger**: datos de la última semana vía API REST (POST JSON).
- Modalidades: Automática semanal o Manual por hora exacta.

---

## 📂 Estructura del Proyecto

```
programa/
│
├── main.py                    # 🖥️  Centro de Control - Aplicación principal (GUI Tkinter)
├── ia_analitica.py            # 🤖  Motor de IA: Isolation Forest + Reglas de Asociación + PDF
├── gestor_archivos.py         # 📁  CRUD CSV, sistema de espejos, configuración binaria
├── gestor_espejo.py           # 🔒  Gestor de respaldo cifrado (pickle + base64)
├── Guardar_en_bd.pyw          # 🗄️  Migración CSV → MySQL (XAMPP/MariaDB)
│
├── config_sistema.dat         # ⚙️  Configuración serializada (generado automáticamente)
├── .env                       # 🔑  Variables de entorno (credenciales)
│
├── historial/                 # 📊  Directorio de datos (generado automáticamente)
│   ├── detecciones.csv        #     Archivo principal de detecciones
│   └── espejo_detecciones.csv #     Copia espejo para auto-reparación
│
├── reportes_IA/               # 📄  PDFs generados por el módulo de IA
│
├── BD/
│   └── sistemamonitorizacion.sql  # 🗃️  Schema y datos de la base de datos MariaDB
│
├── Codigo_Rasberry/           # 🍓  Código para la Raspberry Pi 4B
│   ├── main.py                #     Script principal de vigilancia y detección
│   ├── yolo26n_ncnn_model/    #     Modelo YOLO exportado a formato NCNN
│   └── yolo26n_ncnn_model.zip #     Respaldo comprimido del modelo
│
└── Pagina en host/            # 🌐  Aplicación Web PHP (Hostinger)
    ├── index.php              #     Login de usuarios
    ├── dashboard.php          #     Panel principal
    ├── detecciones.php        #     Tabla de detecciones con filtros
    ├── graficos.php           #     Visualizaciones y estadísticas
    ├── patrones_ia.php        #     Análisis de patrones con IA
    ├── api_subida.php         #     API REST para recibir datos desde la PC
    ├── agregarUsuarios.php    #     Gestión de usuarios
    ├── db.php                 #     Configuración de conexión a BD
    └── ...
```

---

## 🖥️ Requisitos del Sistema

### PC con Windows (Centro de Control)

| Requisito | Detalle |
|---|---|
| Sistema Operativo | Windows 10/11 |
| Python | 3.9 o superior |
| XAMPP | Con MySQL/MariaDB activo |
| Puerto USB | Para conexión serial con Raspberry Pi |

**Dependencias Python (PC):**
```bash
pip install pyserial sv-ttk scikit-learn pandas reportlab mysql-connector-python requests
```

### Raspberry Pi 4B (Nodo de Detección)

| Requisito | Detalle |
|---|---|
| Hardware | Raspberry Pi 4B (2GB+ RAM recomendado) |
| OS | Raspberry Pi OS (64-bit recomendado) |
| Cámara | USB o módulo CSI compatible |
| Conexión | Cable USB-C a PC (modo Serial USB Gadget) |

**Dependencias Python (Raspberry Pi):**
```bash
pip install ultralytics opencv-python pyserial
```

> **Nota:** El modelo NCNN (`yolo26n_ncnn_model/`) ya está optimizado para la RPi. No requiere CUDA ni GPU.

---

## ⚙️ Instalación y Configuración

### 1. Configurar la Base de Datos (XAMPP)

```bash
# 1. Iniciar XAMPP (Apache + MySQL)
# 2. Importar el schema desde phpMyAdmin:
#    Base de datos → Importar → BD/sistemamonitorizacion.sql
```

### 2. Configurar la Raspberry Pi

```bash
# Habilitar modo USB Gadget Serial en la RPi
echo "dtoverlay=dwc2" | sudo tee -a /boot/config.txt
echo "dwc2" | sudo tee -a /etc/modules
echo "g_serial" | sudo tee -a /etc/modules

# Copiar archivos del proyecto
scp -r Codigo_Rasberry/ pi@<IP_RASPBERRY>:~/vigilancia/

# En la Raspberry Pi:
cd ~/vigilancia/Codigo_Rasberry
python main.py
```

### 3. Ejecutar el Centro de Control (PC)

```bash
# Clonar o copiar la carpeta programa/ en la PC

# Instalar dependencias
pip install pyserial sv-ttk scikit-learn pandas reportlab mysql-connector-python requests

# Ejecutar la aplicación
python main.py
```

### 4. Configuración Inicial

Al iniciar la aplicación por primera vez:
1. Haz clic en **⚙ CONFIGURAR**.
2. Asigna un nombre al archivo de reporte (ej: `detecciones`).
3. Selecciona el modo de migración local: **Automático** (11AM y 11PM) o **Manual**.
4. Configura la sincronización a nube: **Semanal** o **Manual por hora**.
5. Haz clic en **💾 GUARDAR TODO**.

---

## 🚀 Uso

### Operación Normal

Una vez configurado, el sistema opera de forma **completamente autónoma**:

```
1. La Raspberry Pi detecta objetos en tiempo real con la cámara.
2. Cuando hay un cambio estable en la escena, envía los datos por Serial USB a la PC.
3. La PC registra los datos en el CSV y los muestra en la tabla en vivo.
4. La IA evalúa cada registro: si es anomalía → alerta visual + sonora inmediata.
5. A las horas configuradas → migración automática CSV → MySQL (XAMPP).
6. Semanalmente (o a la hora configurada) → sync automático a Hostinger.
```

### Generación de Reporte IA

1. Haz clic en **📄 REPORTE IA** en la ventana principal.
2. Selecciona el periodo de análisis (7 días, 30 días, 6 meses, etc.).
3. El sistema analiza el historial completo con Isolation Forest.
4. Se genera y abre automáticamente un PDF con todas las anomalías detectadas.

### Reconexión Automática del Puerto Serial

El sistema monitorea los puertos cada 2 segundos. Si la Raspberry Pi se desconecta o reconecta, el sistema lo detecta y notifica automáticamente. No es necesaria ninguna intervención manual.

---

## 🗄️ Base de Datos

### Esquema: `sistemamonitorizacion`

**Tabla `registros_deteccion`:**

| Campo | Tipo | Descripción |
|---|---|---|
| `id_registro` | INT (PK) | Identificador único auto-incremental |
| `id_deteccion_software` | VARCHAR(50) | Origen de la detección (ej: `RPi_Vigilante`) |
| `id_tipo` | INT (FK) | Tipo de objeto detectado |
| `cantidad` | INT | Número de objetos detectados |
| `fecha` | DATE | Fecha de la detección |
| `hora` | TIME | Hora de la detección |

**Mapeo de tipos (`id_tipo`):**

| ID | Objeto |
|---|---|
| 1 | Persona |
| 2 | Carro |
| 3 | Pájaro |
| 4 | Gato |
| 5 | Perro |
| 6 | Arma blanca |
| 7 | Zona Despejada |

### Procedimiento Almacenado

El schema incluye el procedimiento `GestionarRespaldoYRecuperacion` que exporta los registros a un archivo de texto para backup manual.

---

## 🌐 Panel Web

El panel web (ubicado en `Pagina en host/`) es una aplicación PHP desplegada en **Hostinger** con las siguientes secciones:

| Página | Descripción |
|---|---|
| `index.php` | Login con autenticación de usuarios |
| `dashboard.php` | Panel principal con resumen de actividad |
| `detecciones.php` | Tabla completa de detecciones con filtros avanzados |
| `graficos.php` | Gráficas de estadísticas y tendencias |
| `patrones_ia.php` | Visualización de patrones detectados por IA |
| `agregarUsuarios.php` | Gestión de usuarios del sistema |
| `api_subida.php` | Endpoint REST que recibe JSON desde la PC |

### API de Sincronización

**Endpoint:** `POST https://<tu-dominio>/api_subida.php`

**Payload (JSON):**
```json
[
  {
    "id_deteccion_software": "RPi_Vigilante",
    "id_tipo": 1,
    "cantidad": 2,
    "fecha": "2026-06-07",
    "hora": "15:30:00"
  }
]
```

---

## 🧠 Módulo de IA Analítica

### Isolation Forest (Detección de Anomalías)

El modelo se entrena automáticamente al iniciar la aplicación con **todo el historial del CSV**:

- **Mínimo de datos requeridos:** 11 registros históricos.
- **Tasa de contaminación:** 5% (el modelo asume que el 5% de los datos históricos son anomalías).
- **Features utilizadas:** Hora numérica, cantidad de personas, vehículos, animales y armas.

**Evaluación en tiempo real:**
```python
# -1 = Anomalía  |  1 = Normal
prediccion = modelo.predict(features_nuevo_registro)
```

### Reglas de Asociación (Tipo Apriori)

El módulo también implementa un algoritmo de reglas de asociación que descubre patrones como:
- "Por las mañanas, si hay persona, también suele haber carro"
- "Por las noches, se detecta más frecuentemente zona despejada"

Parámetros configurables: `min_support` (default: 5%) y `min_confidence` (default: 50%).

### Reporte PDF

Los reportes se guardan en `reportes_IA/` con el formato `Reporte_Anomalias_YYYYMMDD_HHMMSS.pdf` y contienen:
- Título y descripción del análisis.
- Número total de anomalías detectadas en el periodo.
- Tabla completa con todas las detecciones anómalas (Origen, Detección, Fecha, Hora).

---

## 🔒 Sistema de Respaldo y Auto-Reparación

### Escenarios de Recuperación Automática

| Escenario | Condición | Acción |
|---|---|---|
| 1 | CSV principal eliminado, espejo existe | Restaura desde el espejo |
| 2 | Espejo eliminado, principal existe | Recrea el espejo desde el principal |
| 3 | Ambos existen, desincronizados | Sincroniza el más pequeño con el más grande |
| 4 | Ambos eliminados | Crea archivos nuevos en blanco con headers |

### "Modo Detective"

Si el archivo de configuración `config_sistema.dat` desaparece, el sistema:
1. Escanea la carpeta `historial/` buscando archivos con prefijo `espejo_`.
2. Recupera el nombre original del archivo de datos.
3. Reconstruye la configuración automáticamente.

### Almacenamiento Seguro de Configuración

La configuración se serializa con `pickle` y se codifica en `base64` antes de guardarse en `config_sistema.dat`, protegiendo los datos de edición accidental.

---

## 📸 Objetos Detectados

| Objeto | Clase YOLO | Español | Umbral Confianza |
|---|---|---|---|
| Persona | `person` (0) | `persona` | ≥ 50% |
| Automóvil | `car` (2) | `carro` | ≥ 50% |
| Gato | `cat` (14) | `gato` | ≥ 50% |
| Perro | `dog` (15) | `perro` | ≥ 50% |
| Pájaro | `bird` (16) | `pajaro` | ≥ 50% |
| Arma blanca | `knife` (43) | `arma_blanca` | ≥ 15% |

> **Nota de seguridad:** El umbral de armas blancas es deliberadamente bajo (15%) para maximizar la detección, priorizando la seguridad sobre los falsos positivos.

---

## 🔧 Variables de Entorno

Crea el archivo `.env` en la raíz del proyecto con las siguientes variables si es necesario:

```env
# Configuración de base de datos local (XAMPP)
DB_HOST=localhost
DB_USER=root
DB_PASSWORD=
DB_NAME=sistemamonitorizacion

# Endpoint de la nube
CLOUD_API_URL=https://tu-dominio.hostingersite.com/api_subida.php
```

---

## 📝 Notas Técnicas

- **Puerto Serial RPi:** La Raspberry Pi usa `/dev/ttyGS0` (USB Gadget Serial). La PC lo detecta automáticamente como puerto COM.
- **Baudrate:** 9600 baudios (configurable en ambos extremos).
- **Formato de trama Serial:** `ID_ORIGEN|DETECCION|PC_TIME|PC_TIME` — la fecha/hora la asigna la PC al recibir para garantizar sincronía.
- **Procesamiento de frames:** Se analiza 1 de cada 3 frames (`SALTO_DE_FRAMES = 3`) para optimizar el rendimiento de la RPi.
- **Tamaño de inferencia:** `imgsz=320` — equilibrio entre velocidad y precisión en hardware embebido.

---

## 👥 Autores

Proyecto desarrollado como **Proyecto Integrador de Tecnologías de Información**.

---

*Sistema de Monitorización con IA · Raspberry Pi · YOLOv8 · Isolation Forest · Python · PHP*
