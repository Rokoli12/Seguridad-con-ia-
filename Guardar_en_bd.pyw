import csv
import mysql.connector
from datetime import datetime # <-- IMPORTANTE: Necesario para saber qué día es hoy

# Mapeo exacto de los IDs de tu base de datos MySQL
MAPEO_TIPOS = {
    'persona': 1,
    'carro': 2,
    'pajaro': 3,
    'gato': 4,
    'perro': 5,
    'arma_blanca': 6,
    'Zona Despejada': 7
}

def conectar_bd():
    """Establece conexión con phpMyAdmin / MySQL"""
    return mysql.connector.connect(
        host="localhost",
        user="root",
        password="", 
        database="sistemamonitorizacion"
    )

def migrar_vigentes_a_sql(ruta_csv):
    try:
        conexion = conectar_bd()
        cursor = conexion.cursor()
        
        # Obtenemos la fecha exacta de HOY en el formato de tu CSV (YYYY-MM-DD)
        fecha_hoy = datetime.now().strftime('%Y-%m-%d')
        registros_subidos = 0 # Contador para saber cuántos pasaron el filtro
        
        with open(ruta_csv, mode='r', encoding='utf-8') as f:
            reader = csv.reader(f)
            next(reader, None) # Saltar encabezados
            
            for fila in reader:
                if len(fila) == 4:
                    origen = fila[0]
                    texto_deteccion = fila[1]
                    fecha = fila[2]
                    hora = fila[3]
                    
                    # --- FILTRO MÁGICO: Solo procesar si la fecha coincide con HOY ---
                    if fecha == fecha_hoy:
                        # CASO 1: Zona Despejada
                        if texto_deteccion == "Zona Despejada":
                            cursor.execute(
                                "INSERT INTO registros_deteccion (id_deteccion_software, id_tipo, cantidad, fecha, hora) VALUES (%s, %s, %s, %s, %s)",
                                (origen, MAPEO_TIPOS["Zona Despejada"], 0, fecha, hora)
                            )
                            registros_subidos += 1
                        # CASO 2: Intentar procesar conteos
                        else:
                            elementos = texto_deteccion.split(', ')
                            for item in elementos:
                                partes = item.strip().split(' ')
                                if len(partes) >= 2:
                                    try:
                                        cantidad = int(partes[0])
                                        nombre_obj = partes[1]
                                        
                                        if nombre_obj in MAPEO_TIPOS:
                                            id_t = MAPEO_TIPOS[nombre_obj]
                                            cursor.execute(
                                                "INSERT INTO registros_deteccion (id_deteccion_software, id_tipo, cantidad, fecha, hora) VALUES (%s, %s, %s, %s, %s)",
                                                (origen, id_t, cantidad, fecha, hora)
                                            )
                                            registros_subidos += 1
                                    except ValueError:
                                        continue
                    # -----------------------------------------------------------------
        
        # Confirmamos los guardados
        conexion.commit()
        cursor.close()
        conexion.close()
        
        # ELIMINAMOS EL BLOQUE QUE VACIABA EL ARCHIVO CSV
        # Ahora el archivo se mantiene intacto con todo tu historial.
        
        return True, f"Migración completada.\n\nSe subieron {registros_subidos} registros correspondientes al día de hoy ({fecha_hoy}).\nTu archivo CSV local se conservó intacto."
        
    except Exception as e:
        return False, str(e)