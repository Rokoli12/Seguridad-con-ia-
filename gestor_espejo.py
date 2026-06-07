import pickle
import os
import shutil
import base64  # <-- Nueva librería para ocultar datos
import Guardar_en_bd

ARCHIVO_ESPEJO = "espejo_detecciones.dat"

def verificar_y_restaurar():
    principal = Guardar_en_bd.ARCHIVO_BUFFER
    if not os.path.exists(ARCHIVO_ESPEJO): return False, ""
    
    # Validación de integridad con Base64
    try:
        with open(ARCHIVO_ESPEJO, 'rb') as f:
            datos_ocultos = f.read()
            pickle.loads(base64.b64decode(datos_ocultos)) # Decodifica y prueba
    except:
        if os.path.exists(ARCHIVO_ESPEJO): os.remove(ARCHIVO_ESPEJO)
        return False, ">>> SISTEMA: Espejo ilegible eliminado."

    tamano_espejo = os.stat(ARCHIVO_ESPEJO).st_size
    existe_principal = os.path.exists(principal)
    tamano_principal = os.stat(principal).st_size if existe_principal else 0

    if not existe_principal or tamano_principal < (tamano_espejo - 5):
        shutil.copy(ARCHIVO_ESPEJO, principal)
        return True, ">>> SISTEMA: Datos cifrados recuperados con éxito."
    return False, ""

def escribir_duplicado(fila):
    datos = []
    try:
        if os.path.exists(ARCHIVO_ESPEJO) and os.stat(ARCHIVO_ESPEJO).st_size > 0:
            with open(ARCHIVO_ESPEJO, 'rb') as f:
                contenido = f.read()
                if contenido:
                    # Decodificamos de Base64 antes de usar Pickle
                    datos = pickle.loads(base64.b64decode(contenido))
        
        datos.append(fila)
        
        # Ocultamos: Convertimos a bytes -> Serializamos -> Codificamos a Base64
        datos_binarios = pickle.dumps(datos)
        datos_ocultos = base64.b64encode(datos_binarios)
        
        with open(ARCHIVO_ESPEJO, 'wb') as f:
            f.write(datos_ocultos)
    except:
        # Si falla (corrupto), iniciamos de cero ocultando el dato
        with open(ARCHIVO_ESPEJO, 'wb') as f:
            f.write(base64.b64encode(pickle.dumps([fila])))

def limpiar_espejo():
    with open(ARCHIVO_ESPEJO, 'wb') as f:
        f.write(base64.b64encode(pickle.dumps([])))