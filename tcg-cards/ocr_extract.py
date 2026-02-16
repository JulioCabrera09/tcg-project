#!/usr/bin/env python3
"""
OCR Extractor para Cartas TCG
Extrae: passcode, set_code y nombre de carta
Optimizado para Yu-Gi-Oh!
"""

import sys
import json
import re
import cv2
import numpy as np

try:
    import pytesseract
except ImportError:
    print(json.dumps({"error": "pytesseract not installed"}), file=sys.stderr)
    sys.exit(1)


def preprocess_for_ocr(img):
    """
    Preprocesar imagen para mejorar OCR
    - Convertir a escala de grises
    - Threshold binario adaptativo
    - Reducir ruido
    """
    # Escala de grises
    if len(img.shape) == 3:
        gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    else:
        gray = img
    
    # Threshold adaptativo (mejor para fondos con variación)
    binary = cv2.adaptiveThreshold(
        gray, 255, cv2.ADAPTIVE_THRESH_GAUSSIAN_C, 
        cv2.THRESH_BINARY, 11, 2
    )
    
    # Reducir ruido
    denoised = cv2.fastNlMeansDenoising(binary, h=10)
    
    return denoised


def extract_passcode_region(img):
    """
    Recortar región del passcode (abajo-izquierda)
    YGO: Passcode está en la esquina inferior izquierda
    """
    h, w = img.shape[:2]
    
    # Región inferior izquierda: 25% del ancho, 12% del alto
    roi_h = int(h * 0.12)
    roi_w = int(w * 0.25)
    y = h - roi_h
    x = 0
    
    crop = img[y:h, x:x+roi_w]
    return preprocess_for_ocr(crop)


def extract_setcode_region(img):
    """
    Recortar región del set code (abajo-derecha)
    YGO: Set code está en la esquina inferior derecha
    """
    h, w = img.shape[:2]
    
    # Región inferior derecha: 35% del ancho, 12% del alto
    roi_h = int(h * 0.12)
    roi_w = int(w * 0.35)
    y = h - roi_h
    x = w - roi_w
    
    crop = img[y:h, x:w]
    return preprocess_for_ocr(crop)


def extract_name_region(img):
    """
    Recortar región del nombre (arriba, después del borde)
    YGO: Nombre está en la parte superior central
    """
    h, w = img.shape[:2]
    
    # Región superior: 80% del ancho centrado, 8% del alto
    roi_h = int(h * 0.08)
    roi_w = int(w * 0.80)
    y = int(h * 0.05)  # Empezar 5% desde arriba (skip borde)
    x = int(w * 0.10)  # Centrado
    
    crop = img[y:y+roi_h, x:x+roi_w]
    return preprocess_for_ocr(crop)


def extract_passcode_from_text(text):
    """Extraer passcode de 8 dígitos"""
    # Limpiar texto
    cleaned = re.sub(r'[^0-9]', '', text)
    
    # Buscar 8 dígitos consecutivos
    match = re.search(r'\d{8}', cleaned)
    if match:
        return match.group(0)
    
    # Si tenemos algo cercano a 8 dígitos, intentar corregir
    if 6 <= len(cleaned) <= 10:
        # Tomar los primeros 8 dígitos
        return cleaned[:8] if len(cleaned) >= 8 else None
    
    return None


def extract_setcode_from_text(text):
    """
    Extraer set code estilo YGO: ABCD-EN001
    """
    # Normalizar
    normalized = text.upper()
    normalized = re.sub(r'[—–]', '-', normalized)  # Normalizar guiones
    normalized = re.sub(r'\s+', '', normalized)     # Quitar espacios
    
    # Patrón: 2-8 caracteres alfanuméricos + idioma + 2-4 dígitos
    # Ejemplos: DUDE-EN011, LOB-EN001, YA02-EN001
    pattern = r'([A-Z0-9]{2,8})-?(EN|SP|DE|FR|IT|PT|ES)(\d{2,4})'
    
    match = re.search(pattern, normalized)
    if match:
        prefix = match.group(1)
        lang = match.group(2)
        number = match.group(3)
        
        # Mapeo de idiomas comunes que OCR confunde
        if lang == 'ES':
            lang = 'SP'  # YGO usa SP para español
        
        return f"{prefix}-{lang}{number}"
    
    return None


def extract_card_name_from_text(text):
    """
    Extraer nombre de carta
    - Primera línea legible
    - Filtrar códigos y números
    """
    lines = text.strip().split('\n')
    
    for line in lines:
        line = line.strip()
        
        # Skip líneas vacías o muy cortas
        if len(line) < 3:
            continue
        
        # Skip si es solo números (probablemente passcode)
        if re.match(r'^\d+$', line):
            continue
        
        # Skip si parece un set code
        if re.match(r'^[A-Z0-9]{2,8}-?[A-Z]{2}\d', line):
            continue
        
        # Si tiene longitud razonable, probablemente es el nombre
        if 3 <= len(line) <= 60:
            # Limpiar caracteres extraños del OCR
            cleaned = line.strip(' .,;:')
            return cleaned
    
    return None


def extract_ocr_data(image_path):
    """
    Función principal: extraer todos los datos OCR
    """
    result = {
        'passcode': None,
        'set_code': None,
        'card_name': None,
    }
    
    try:
        # Cargar imagen
        img = cv2.imread(image_path)
        if img is None:
            return result
        
        # 1. Extraer PASSCODE
        try:
            passcode_roi = extract_passcode_region(img)
            passcode_text = pytesseract.image_to_string(
                passcode_roi,
                config='--psm 7 -c tessedit_char_whitelist=0123456789'
            )
            result['passcode'] = extract_passcode_from_text(passcode_text)
        except Exception as e:
            print(f"[ERROR] Passcode extraction: {e}", file=sys.stderr)
        
        # 2. Extraer SET CODE
        try:
            setcode_roi = extract_setcode_region(img)
            setcode_text = pytesseract.image_to_string(
                setcode_roi,
                config='--psm 7'
            )
            result['set_code'] = extract_setcode_from_text(setcode_text)
        except Exception as e:
            print(f"[ERROR] Setcode extraction: {e}", file=sys.stderr)
        
        # 3. Extraer NOMBRE
        try:
            name_roi = extract_name_region(img)
            name_text = pytesseract.image_to_string(
                name_roi,
                config='--psm 7'
            )
            result['card_name'] = extract_card_name_from_text(name_text)
        except Exception as e:
            print(f"[ERROR] Name extraction: {e}", file=sys.stderr)
        
    except Exception as e:
        print(f"[ERROR] General OCR error: {e}", file=sys.stderr)
    
    return result


def main():
    if len(sys.argv) < 2:
        print(json.dumps({"error": "No image path provided"}))
        sys.exit(1)
    
    image_path = sys.argv[1]
    result = extract_ocr_data(image_path)
    
    # Output JSON
    print(json.dumps(result))


if __name__ == "__main__":
    main()