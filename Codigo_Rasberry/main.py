import cv2
import serial
from ultralytics import YOLO
import time

# --- CONFIGURACIÓN ---
PUERTO_SERIAL = '/dev/ttyGS0' 
BAUDRATE = 9600

# Diccionario de traducción
TRADUCCION = {
    'person': 'persona', 'car': 'carro', 'cat': 'gato', 
    'dog': 'perro', 'bird': 'pajaro', 'knife': 'arma_blanca',
    'cell phone': 'celular'
}

# Clases de interés (Filtrado para velocidad)
CLASES_SEGURIDAD = [0, 2, 14, 15, 16, 43]

# Cargar modelo optimizado a NCNN para máximo rendimiento en la Raspberry Pi 4B
# Apuntamos a la carpeta exportada tal como solicitaste
model = YOLO("yolo26n_ncnn_model") 

def inicializar_serial():
    try:
        ser = serial.Serial(PUERTO_SERIAL, BAUDRATE, timeout=1)
        print(f"Conectado a {PUERTO_SERIAL}")
        return ser
    except Exception as e:
        print(f"Error abriendo puerto serial: {e}")
        return None

def formatear_resumen(conteo):
    if not conteo:
        return "Zona Despejada"
    # Crea un string tipo: "2 persona, 1 perro"
    items = [f"{cant} {obj}" for obj, cant in conteo.items()]
    return ", ".join(items)

def ejecutar_vigilancia():
    ser = inicializar_serial()
    
    # Configuración de cámara optimizada y balanceada
    cap = cv2.VideoCapture(0)
    cap.set(cv2.CAP_PROP_FRAME_WIDTH, 416) # Leve aumento para detectar objetos pequeños
    cap.set(cv2.CAP_PROP_FRAME_HEIGHT, 312)
    cap.set(cv2.CAP_PROP_FPS, 30)

    # Variables de estado
    ultima_resumen_enviado = ""
    conteo_pendiente = {}
    contador_estabilidad = 0
    UMBRAL_ESTABILIDAD = 3 # Cuantas veces seguidas debe ver lo mismo para enviar
    
    frame_count = 0
    SALTO_DE_FRAMES = 3 # Procesar 1 de cada 3 frames (Aumenta FPS drásticamente)

    print("--- VIGILANCIA OPTIMIZADA INICIADA ---")

    while cap.isOpened():
        success, frame = cap.read()
        if not success: break
        
        frame_count += 1
        
        # 1. OPTIMIZACIÓN DE VELOCIDAD:
        # Si no es el frame que nos toca, lo saltamos y seguimos al siguiente
        if frame_count % SALTO_DE_FRAMES != 0:
            continue

        # 2. INFERENCIA
        # conf=0.15: Bajamos aún más el filtro inicial para forzar a la IA a "escupir" cualquier cosa que se parezca a un cuchillo
        results = model.predict(frame, imgsz=320, conf=0.15, verbose=False, classes=CLASES_SEGURIDAD)

        conteo_actual = {}
        
        if results and len(results[0].boxes) > 0:
            for box in results[0].boxes:
                cls_id = int(box.cls[0])
                confianza = float(box.conf[0]) # Obtenemos el porcentaje de seguridad
                
                # --- LÓGICA DE CONFIANZA SELECTIVA ---
                # Cuchillo (43): Se acepta si supera apenas el 15% de confianza
                if cls_id == 43 and confianza < 0.15:
                    continue
                # Objetos grandes (Personas, Autos, Perros): Se exigen al menos 50% de confianza
                elif cls_id != 43 and confianza < 0.50:
                    continue
                    
                nom_en = model.names[cls_id]
                nom_es = TRADUCCION.get(nom_en, nom_en)
                conteo_actual[nom_es] = conteo_actual.get(nom_es, 0) + 1
        
        # Generamos el texto de lo que estamos viendo AHORA
        resumen_actual = formatear_resumen(conteo_actual)

        # 3. LÓGICA DE DETECCIÓN INTELIGENTE
        # Comparamos lo que vemos ahora con lo último que ENVIAMOS a la PC
        if resumen_actual != ultima_resumen_enviado:
            # Si hay una diferencia, verificamos si es estable (para evitar parpadeos)
            if resumen_actual == conteo_pendiente:
                contador_estabilidad += 1
            else:
                conteo_pendiente = resumen_actual
                contador_estabilidad = 0 # Reseteamos si cambia bruscamente
            
            # Si la imagen se mantiene igual por 'UMBRAL' ciclos, confirmamos el cambio
            if contador_estabilidad >= UMBRAL_ESTABILIDAD:
                # ENVIAR A LA PC
                # NOTA: Enviamos "PC_TIME" en fecha y hora para que la PC ponga su hora real
                msg = f"RPi_Vigilante|{resumen_actual}|PC_TIME|PC_TIME"
                
                print(f">> Cambio detectado: {resumen_actual}") # Debug en consola RPi
                
                if ser:
                    try:
                        ser.write((msg + '\n').encode('utf-8'))
                        ser.flush()
                        ultima_resumen_enviado = resumen_actual # Actualizamos memoria
                        contador_estabilidad = 0
                    except Exception as e:
                        print(f"Error envío: {e}")
                        # Intentar reconectar si se pierde conexión
                        ser = inicializar_serial()
        else:
            # Si es igual a lo enviado, reseteamos contadores pendientes
            contador_estabilidad = 0
            conteo_pendiente = ""

    cap.release()
    if ser: ser.close()

if __name__ == "__main__":
    ejecutar_vigilancia()