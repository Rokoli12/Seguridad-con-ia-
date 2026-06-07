import csv
import os
import shutil
import pickle
import base64

ARCHIVO_ESTADO_BIN = "config_sistema.dat"

def obtener_ruta_espejo(ruta_p):
    folder = os.path.dirname(ruta_p)
    nombre = os.path.basename(ruta_p)
    return os.path.join(folder, f"espejo_{nombre}")

def crear_archivo_si_no_existe(ruta):
    """Crea el CSV principal y su espejo con encabezados si no existen."""
    ruta_e = obtener_ruta_espejo(ruta)
    headers = ["Origen", "Deteccion", "fecha", "hora"]
    
    # Crear carpeta si no existe
    folder = os.path.dirname(ruta)
    if folder and not os.path.exists(folder):
        os.makedirs(folder)

    for r in [ruta, ruta_e]:
        if not os.path.exists(r):
            with open(r, mode='w', newline='', encoding='utf-8') as f:
                writer = csv.writer(f)
                writer.writerow(headers)

def guardar_estado_binario(config):
    with open(ARCHIVO_ESTADO_BIN, 'wb') as f:
        f.write(base64.b64encode(pickle.dumps(config)))

def leer_estado_binario():
    default = {"nombre_archivo": "detecciones.csv", "modo": "FIJO", "hora": "11:00"}
    if not os.path.exists(ARCHIVO_ESTADO_BIN):
        return default
    try:
        with open(ARCHIVO_ESTADO_BIN, 'rb') as f:
            return pickle.loads(base64.b64decode(f.read()))
    except:
        return default

def escribir_en_csv(ruta, fila):
    with open(ruta, mode='a', newline='', encoding='utf-8') as f:
        writer = csv.writer(f)
        writer.writerow(fila)

def gestionar_espejo(ruta_p, fila):
    ruta_e = obtener_ruta_espejo(ruta_p)
    escribir_en_csv(ruta_e, fila)
    if not os.path.exists(ruta_p):
        shutil.copy(ruta_e, ruta_p)

def renombrar_todo_el_sistema(ruta_v, ruta_n):
    if ruta_v == ruta_n: return True
    esp_v = obtener_ruta_espejo(ruta_v)
    esp_n = obtener_ruta_espejo(ruta_n)
    try:
        if os.path.exists(ruta_v):
            if os.path.exists(ruta_n): os.remove(ruta_n)
            os.rename(ruta_v, ruta_n)
        if os.path.exists(esp_v):
            if os.path.exists(esp_n): os.remove(esp_n)
            os.rename(esp_v, esp_n)
        return True
    except Exception as e:
        print(f"Error al renombrar: {e}")
        return False

def obtener_todos_los_registros(ruta):
    registros = []
    if not os.path.exists(ruta): return registros
    with open(ruta, mode='r', encoding='utf-8') as f:
        reader = csv.reader(f)
        next(reader, None) # Saltar encabezado
        for row in reader: 
            if row: registros.append(row)
    return registros