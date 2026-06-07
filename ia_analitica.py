import pandas as pd
from sklearn.ensemble import IsolationForest
import os
import csv
from datetime import datetime

# Para el PDF
from reportlab.lib.pagesizes import letter
from reportlab.lib import colors
from reportlab.platypus import SimpleDocTemplate, Table, TableStyle, Paragraph, Spacer
from reportlab.lib.styles import getSampleStyleSheet

class AnalizadorIA:
    def __init__(self, ruta_csv):
        self.ruta_csv = ruta_csv
        self.modelo = None
        self.entrenado = False
        self.entrenar_modelo()

    def extraer_caracteristicas(self, fila):
        try:
            hora_str = fila[3]
            h, m, s = map(int, hora_str.split(':'))
            hora_num = h + m / 60.0
        except:
            hora_num = 12.0 # fallback
            
        deteccion = fila[1].lower()
        personas = 0
        vehiculos = 0
        animales = 0
        armas = 0
        
        if "zona despejada" not in deteccion:
            elementos = deteccion.split(',')
            for item in elementos:
                partes = item.strip().split(' ')
                if len(partes) >= 2:
                    try:
                        cant = int(partes[0])
                        obj = partes[1]
                        if obj in ['persona']: personas += cant
                        elif obj in ['carro']: vehiculos += cant
                        elif obj in ['gato', 'perro', 'pajaro']: animales += cant
                        elif obj in ['arma_blanca']: armas += cant
                    except:
                        pass
        return [hora_num, personas, vehiculos, animales, armas]

    def entrenar_modelo(self):
        """Lee el CSV histórico y entrena el Isolation Forest."""
        if not os.path.exists(self.ruta_csv):
            print("[IA] No hay CSV para entrenar.")
            return
            
        datos_entrenamiento = []
        try:
            with open(self.ruta_csv, mode='r', encoding='utf-8') as f:
                reader = csv.reader(f)
                next(reader, None) # Saltar encabezados
                for row in reader:
                    if len(row) == 4:
                        features = self.extraer_caracteristicas(row)
                        datos_entrenamiento.append(features)
        except Exception as e:
            print(f"[IA] Error al leer CSV para entrenar: {e}")
            return
            
        if len(datos_entrenamiento) > 10:
            df = pd.DataFrame(datos_entrenamiento, columns=['Hora', 'Personas', 'Vehiculos', 'Animales', 'Armas'])
            # Isolation forest asume que un ~5% de los datos históricos son anomalías
            self.modelo = IsolationForest(contamination=0.05, random_state=42)
            self.modelo.fit(df)
            self.entrenado = True
            print(f"[IA] Modelo entrenado con {len(datos_entrenamiento)} registros históricos.")
        else:
            print(f"[IA] Datos insuficientes para entrenar ({len(datos_entrenamiento)}/11 requeridos).")

    def evaluar_en_vivo(self, fila):
        """Devuelve True si la fila es una anomalía, False si es normal."""
        # REGLA DURA: Siempre marcaremos el arma blanca como anomalía crítica para seguridad
        if "arma_blanca" in fila[1].lower():
            return True
            
        if not self.entrenado or self.modelo is None:
            return False
            
        features = self.extraer_caracteristicas(fila)
        df_nuevo = pd.DataFrame([features], columns=['Hora', 'Personas', 'Vehiculos', 'Animales', 'Armas'])
        prediccion = self.modelo.predict(df_nuevo)
        
        # -1 significa anomalía, 1 significa normal en IsolationForest
        return prediccion[0] == -1

    def generar_reporte_pdf(self, dias_filtro=None):
        """Genera un reporte PDF con todas las anomalías filtradas por tiempo (optimizado en lote)."""
        carpeta_reportes = "reportes_IA"
        if not os.path.exists(carpeta_reportes):
            os.makedirs(carpeta_reportes)
            
        fecha_str = datetime.now().strftime("%Y%m%d_%H%M%S")
        ruta_pdf = os.path.abspath(os.path.join(carpeta_reportes, f"Reporte_Anomalias_{fecha_str}.pdf"))
        
        anomalias = []
        filas_filtradas = []
        ahora = datetime.now()
        
        if os.path.exists(self.ruta_csv):
            with open(self.ruta_csv, mode='r', encoding='utf-8') as f:
                reader = csv.reader(f)
                next(reader, None) # saltar encabezado
                for row in reader:
                    if len(row) == 4:
                        # Filtrado por fecha
                        incluir = True
                        if dias_filtro is not None:
                            try:
                                # Las fechas en el CSV asumen el formato YYYY-MM-DD
                                dt_registro = datetime.strptime(row[2], "%Y-%m-%d")
                                if (ahora - dt_registro).days > dias_filtro:
                                    incluir = False
                            except:
                                pass # Si la fecha está mal formada, no filtramos por seguridad
                        
                        if incluir:
                            filas_filtradas.append(row)
                            
        # --- OPTIMIZACIÓN: EVALUACIÓN EN LOTE (BATCH PREDICITON) ---
        if filas_filtradas:
            if not self.entrenado or self.modelo is None:
                # Si no hay modelo entrenado, solo usamos la regla dura del arma_blanca
                for fila in filas_filtradas:
                    if "arma_blanca" in fila[1].lower():
                        anomalias.append(fila)
            else:
                features_list = []
                filas_para_ml = []
                
                # Pre-procesamos
                for fila in filas_filtradas:
                    # Regla dura crítica
                    if "arma_blanca" in fila[1].lower():
                        anomalias.append(fila)
                    else:
                        features_list.append(self.extraer_caracteristicas(fila))
                        filas_para_ml.append(fila)
                
                # Evaluación masiva y rápida
                if features_list:
                    df_lote = pd.DataFrame(features_list, columns=['Hora', 'Personas', 'Vehiculos', 'Animales', 'Armas'])
                    predicciones = self.modelo.predict(df_lote)
                    for i, pred in enumerate(predicciones):
                        if pred == -1: # Anomalía
                            anomalias.append(filas_para_ml[i])
                            
        # Crear PDF con ReportLab
        doc = SimpleDocTemplate(ruta_pdf, pagesize=letter)
        elementos = []
        estilos = getSampleStyleSheet()
        
        titulo = Paragraph("Reporte de Anomalías Detectadas", estilos['Title'])
        elementos.append(titulo)
        elementos.append(Spacer(1, 12))
        
        desc_texto = f"El modelo de Isolation Forest analizó los registros. Se encontraron {len(anomalias)} eventos inusuales o críticos en el periodo seleccionado."
        desc = Paragraph(desc_texto, estilos['Normal'])
        elementos.append(desc)
        elementos.append(Spacer(1, 12))
        
        if anomalias:
            data_tabla = [["Origen", "Detección", "Fecha", "Hora"]] + anomalias
            tabla = Table(data_tabla, colWidths=[80, 200, 80, 80])
            tabla.setStyle(TableStyle([
                ('BACKGROUND', (0,0), (-1,0), colors.HexColor('#0078D4')),
                ('TEXTCOLOR', (0,0), (-1,0), colors.whitesmoke),
                ('ALIGN', (0,0), (-1,-1), 'CENTER'),
                ('FONTNAME', (0,0), (-1,0), 'Helvetica-Bold'),
                ('BOTTOMPADDING', (0,0), (-1,0), 10),
                ('BACKGROUND', (0,1), (-1,-1), colors.HexColor('#F3F2F1')),
                ('GRID', (0,0), (-1,-1), 1, colors.black)
            ]))
            elementos.append(tabla)
        else:
            elementos.append(Paragraph("No se encontraron anomalías en el historial.", estilos['Normal']))
            
        doc.build(elementos)
        return ruta_pdf

    def generar_reglas_asociacion(self, min_support=0.05, min_confidence=0.5):
        """Genera reglas de asociación usando una implementación simple tipo Apriori."""
        if not os.path.exists(self.ruta_csv):
            return []
            
        transacciones = []
        conteo_items = {}
        
        try:
            with open(self.ruta_csv, mode='r', encoding='utf-8') as f:
                reader = csv.reader(f)
                next(reader, None) # Saltar encabezados
                for row in reader:
                    if len(row) == 4:
                        features = self.extraer_caracteristicas(row)
                        # features: [hora_num, personas, vehiculos, animales, armas]
                        hora_num = features[0]
                        if 0 <= hora_num < 6: periodo = "Madrugada"
                        elif 6 <= hora_num < 12: periodo = "Mañana"
                        elif 12 <= hora_num < 18: periodo = "Tarde"
                        else: periodo = "Noche"
                        
                        items_presentes = [periodo]
                        if features[1] > 0: items_presentes.append("Persona")
                        if features[2] > 0: items_presentes.append("Vehículo")
                        if features[3] > 0: items_presentes.append("Animal")
                        if features[4] > 0: items_presentes.append("Arma")
                        
                        # Solo consideramos transacciones que tengan al menos 1 objeto además de la hora
                        # o guardamos todas para ver qué pasa, mejor todas para tener un conteo real.
                        transacciones.append(items_presentes)
                        
                        for item in items_presentes:
                            conteo_items[item] = conteo_items.get(item, 0) + 1
        except Exception as e:
            print(f"[IA] Error al leer CSV para reglas: {e}")
            return []
            
        total_trx = len(transacciones)
        if total_trx == 0: return []
        
        # Filtrar items frecuentes (soporte > min_support)
        items_frecuentes = {k: v for k, v in conteo_items.items() if (v / total_trx) >= min_support}
        
        # Para hacer reglas A -> B, buscaremos pares frecuentes
        conteo_pares = {}
        for trx in transacciones:
            # Filtrar la trx solo con items frecuentes
            trx_freq = [item for item in trx if item in items_frecuentes]
            # Generar pares
            for i in range(len(trx_freq)):
                for j in range(i+1, len(trx_freq)):
                    # Asegurar orden para contar correctamente (frozenset es mejor pero listas ordenadas es fácil)
                    par = frozenset([trx_freq[i], trx_freq[j]])
                    conteo_pares[par] = conteo_pares.get(par, 0) + 1
                    
        reglas = []
        for par, conteo_par in conteo_pares.items():
            soporte_par = conteo_par / total_trx
            if soporte_par >= min_support:
                item_A, item_B = list(par)
                
                # Regla A -> B
                conf_A_B = conteo_par / conteo_items[item_A]
                if conf_A_B >= min_confidence:
                    reglas.append({
                        "antecedente": [item_A],
                        "consecuente": [item_B],
                        "soporte": soporte_par,
                        "confianza": conf_A_B
                    })
                    
                # Regla B -> A
                conf_B_A = conteo_par / conteo_items[item_B]
                if conf_B_A >= min_confidence:
                    reglas.append({
                        "antecedente": [item_B],
                        "consecuente": [item_A],
                        "soporte": soporte_par,
                        "confianza": conf_B_A
                    })
                    
        # Filtrar reglas obvias (como Periodo -> Periodo, lo cual no pasará porque un registro solo tiene 1 periodo)
        # Ordenar reglas por confianza
        reglas.sort(key=lambda x: x['confianza'], reverse=True)
        return reglas
