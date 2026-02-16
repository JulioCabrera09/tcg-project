#!/usr/bin/env python3
"""
OpenCV Card Matcher - Versión mejorada con validación robusta
Mejoras principales:
- Score normalizado (0.0 a 1.0) en lugar de conteo de inliers
- Validación de ratio de inliers vs matches totales
- Mejor manejo de errores y edge cases
- Múltiples criterios de validación geométrica
"""

import cv2
import sys
import json
import numpy as np
import os

# ============================================
# CONFIGURACIÓN DE UMBRALES (MÁS ESTRICTOS)
# ============================================
CONFIG = {
    # Feature matching
    'lowe_ratio': 0.72,              # Ratio de Lowe (0.7-0.75 es óptimo, 0.72 es buen balance)
    'min_good_matches': 20,          # Mínimo de matches después de ratio test (aumentado de 15)
    
    # Validación geométrica
    'ransac_threshold': 4.0,         # Threshold RANSAC en píxeles (reducido de 5.0 para ser más estricto)
    'min_inliers': 30,               # Mínimo de inliers geométricos (aumentado de 25)
    'min_inlier_ratio': 0.55,        # Mínimo ratio de inliers/good_matches (nuevo: 55%)
    
    # Score final
    'min_confidence_score': 0.75,    # Score mínimo normalizado para match=True (0.0-1.0)
    
    # Feature detection
    'sift_features': 800,            # Número de features SIFT a detectar (aumentado)
    'orb_features': 1500,            # Número de features ORB si SIFT no está disponible
}


def crop_art_area(img):
    """
    Recorta la imagen para quedarse solo con el área aproximada de la ilustración.
    Esto elimina los bordes de la carta que causan falsos positivos.
    
    Mejora: Añadida validación de dimensiones mínimas
    """
    h, w = img.shape
    
    # Verificar que la imagen sea lo suficientemente grande
    if h < 100 or w < 100:
        return img
    
    # Estrategia: Quedarse con el "corazón" superior de la carta
    # Yugioh/Pokemon/Magic tienen el arte en la mitad superior
    # Eje Y: Del 10% al 55% (El área del dibujo)
    # Eje X: Del 15% al 85% (Quitamos bordes laterales)
    
    y1 = int(h * 0.10)
    y2 = int(h * 0.55)
    x1 = int(w * 0.15)
    x2 = int(w * 0.85)
    
    # Validación de que el crop sea válido
    if y2 <= y1 or x2 <= x1 or (y2 - y1) < 50 or (x2 - x1) < 50:
        return img
        
    cropped = img[y1:y2, x1:x2]
    
    # Verificar que el resultado no sea demasiado pequeño
    if cropped.shape[0] < 50 or cropped.shape[1] < 50:
        return img
    
    return cropped


def preprocess_image(img):
    """
    NUEVO: Preprocesamiento mejorado para normalizar iluminación
    - CLAHE para ecualización adaptativa
    - Reduce impacto de reflejos y sombras
    """
    # Aplicar CLAHE (Contrast Limited Adaptive Histogram Equalization)
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
    enhanced = clahe.apply(img)
    return enhanced


def calculate_confidence_score(inliers_count, good_matches_count, total_kp1, total_kp2):
    """
    NUEVO: Calcula un score de confianza normalizado (0.0 a 1.0)
    
    Considera múltiples factores:
    1. Ratio de inliers vs good matches (peso: 40%)
    2. Número absoluto de inliers (peso: 35%)
    3. Ratio de inliers vs keypoints totales (peso: 25%)
    
    Returns: float entre 0.0 y 1.0
    """
    if good_matches_count == 0:
        return 0.0
    
    # Factor 1: Ratio de inliers/good_matches
    # Valores altos indican consistencia geométrica fuerte
    inlier_ratio = inliers_count / good_matches_count
    inlier_ratio_score = min(1.0, inlier_ratio / 0.7)  # Normalizado: 70% = score 1.0
    
    # Factor 2: Cantidad absoluta de inliers
    # Más inliers = más confianza (con saturación)
    inlier_count_score = min(1.0, inliers_count / 100.0)  # Saturación en 100 inliers
    
    # Factor 3: Ratio vs keypoints totales
    # Verifica que los matches no sean una fracción minúscula de los features
    min_kp = min(total_kp1, total_kp2)
    kp_ratio = inliers_count / max(1, min_kp)
    kp_ratio_score = min(1.0, kp_ratio / 0.15)  # 15% de cobertura = score 1.0
    
    # Ponderación
    final_score = (
        0.40 * inlier_ratio_score +
        0.35 * inlier_count_score +
        0.25 * kp_ratio_score
    )
    
    return final_score


def compare_images(base_img_path, candidate_path):
    """
    Compara dos imágenes y retorna un diccionario con métricas detalladas
    
    Returns:
        dict con keys: score (float 0-1), inliers (int), good_matches (int), valid (bool)
    """
    result = {
        'score': 0.0,
        'inliers': 0,
        'good_matches': 0,
        'valid': False,
        'error': None
    }
    
    # Validar que el archivo existe
    if not os.path.exists(candidate_path):
        result['error'] = f"File not found: {candidate_path}"
        return result
    
    if not os.path.exists(base_img_path):
        result['error'] = f"Base image not found: {base_img_path}"
        return result

    # 1. Cargar imágenes
    try:
        img1 = cv2.imread(base_img_path, cv2.IMREAD_GRAYSCALE)
        img2 = cv2.imread(candidate_path, cv2.IMREAD_GRAYSCALE)
    except Exception as e:
        result['error'] = f"Error loading images: {str(e)}"
        return result

    if img1 is None or img2 is None:
        result['error'] = "Failed to load one or both images"
        return result

    # 2. RECORTAR área de arte
    img1 = crop_art_area(img1)
    img2 = crop_art_area(img2)
    
    # 3. NUEVO: Preprocesar para normalizar iluminación
    img1 = preprocess_image(img1)
    img2 = preprocess_image(img2)

    # 4. Inicializar detector
    try:
        # SIFT es más robusto pero requiere opencv-contrib
        detector = cv2.SIFT_create(nfeatures=CONFIG['sift_features'])
        norm = cv2.NORM_L2
    except AttributeError:
        # Fallback a ORB
        detector = cv2.ORB_create(nfeatures=CONFIG['orb_features'])
        norm = cv2.NORM_HAMMING
    except Exception as e:
        result['error'] = f"Detector creation failed: {str(e)}"
        return result

    # 5. Detectar keypoints y descriptores
    try:
        kp1, des1 = detector.detectAndCompute(img1, None)
        kp2, des2 = detector.detectAndCompute(img2, None)
    except Exception as e:
        result['error'] = f"Feature detection failed: {str(e)}"
        return result

    # Validar que se detectaron suficientes features
    if des1 is None or des2 is None:
        result['error'] = "No descriptors found"
        return result
    
    if len(kp1) < 10 or len(kp2) < 10:
        result['error'] = f"Insufficient keypoints: {len(kp1)}, {len(kp2)}"
        return result

    # 6. Matching con BFMatcher
    bf = cv2.BFMatcher(norm)
    
    try:
        matches = bf.knnMatch(des1, des2, k=2)
    except cv2.error as e:
        result['error'] = f"Matching failed: {str(e)}"
        return result
    except Exception as e:
        result['error'] = f"Unexpected matching error: {str(e)}"
        return result

    # 7. Lowe's Ratio Test
    good = []
    for match_pair in matches:
        if len(match_pair) >= 2:
            m, n = match_pair
            if m.distance < CONFIG['lowe_ratio'] * n.distance:
                good.append(m)
    
    result['good_matches'] = len(good)
    
    # Verificar mínimo de good matches
    if len(good) < CONFIG['min_good_matches']:
        result['error'] = f"Insufficient good matches: {len(good)} < {CONFIG['min_good_matches']}"
        return result

    # 8. Verificación Geométrica con RANSAC
    src_pts = np.float32([kp1[m.queryIdx].pt for m in good]).reshape(-1, 1, 2)
    dst_pts = np.float32([kp2[m.trainIdx].pt for m in good]).reshape(-1, 1, 2)

    try:
        # RANSAC para encontrar homografía
        M, mask = cv2.findHomography(
            src_pts, 
            dst_pts, 
            cv2.RANSAC, 
            CONFIG['ransac_threshold']
        )
        
        if mask is None or M is None:
            result['error'] = "Homography computation failed"
            return result
        
        # Contar inliers
        matchesMask = mask.ravel().tolist()
        inliers_count = sum(matchesMask)
        result['inliers'] = inliers_count
        
        # NUEVO: Verificar ratio de inliers
        inlier_ratio = inliers_count / len(good)
        
        # Validaciones estrictas
        if inliers_count < CONFIG['min_inliers']:
            result['error'] = f"Insufficient inliers: {inliers_count} < {CONFIG['min_inliers']}"
            return result
        
        if inlier_ratio < CONFIG['min_inlier_ratio']:
            result['error'] = f"Low inlier ratio: {inlier_ratio:.2f} < {CONFIG['min_inlier_ratio']}"
            return result
        
        # NUEVO: Validar que la homografía sea razonable
        # Una homografía válida no debe tener valores extremos
        if not is_valid_homography(M):
            result['error'] = "Invalid homography (extreme transformation)"
            return result
        
        # Calcular score de confianza normalizado
        confidence = calculate_confidence_score(
            inliers_count, 
            len(good), 
            len(kp1), 
            len(kp2)
        )
        
        result['score'] = confidence
        result['valid'] = True
        
        return result

    except cv2.error as e:
        result['error'] = f"RANSAC failed: {str(e)}"
        return result
    except Exception as e:
        result['error'] = f"Geometric verification error: {str(e)}"
        return result


def is_valid_homography(H):
    """
    NUEVO: Valida que la matriz de homografía sea razonable
    Rechaza transformaciones extremas que indican falsos positivos
    """
    if H is None:
        return False
    
    try:
        # Verificar determinante (no debe ser cercano a 0 o extremadamente grande)
        det = np.linalg.det(H[:2, :2])
        
        if abs(det) < 0.1 or abs(det) > 10.0:
            return False
        
        # Verificar que no haya valores extremos en la matriz
        max_val = np.max(np.abs(H))
        if max_val > 100:
            return False
        
        return True
        
    except:
        return False


def main():
    """Función principal"""
    try:
        # Parsear argumentos
        if len(sys.argv) < 3:
            print(json.dumps({"error": "Missing arguments"}), file=sys.stderr)
            sys.exit(1)
        
        base_image = sys.argv[1]
        candidates_json = sys.argv[2]
        candidates = json.loads(candidates_json)
        
    except json.JSONDecodeError as e:
        print(json.dumps({"error": f"Invalid JSON: {str(e)}"}), file=sys.stderr)
        sys.exit(1)
    except Exception as e:
        print(json.dumps({"error": f"Argument parsing failed: {str(e)}"}), file=sys.stderr)
        sys.exit(1)

    if not candidates:
        print(json.dumps({
            "match": False,
            "error": "No candidates provided",
            "score": 0.0
        }))
        sys.exit(0)

    # Comparar con cada candidato
    best_candidate = None
    best_result = None
    best_score = 0.0

    for c in candidates:
        if 'path' not in c or 'id' not in c:
            continue
        
        result = compare_images(base_image, c["path"])
        
        # Logging para debugging (a stderr para no contaminar JSON output)
        print(f"[DEBUG] Candidate {c['id']}: score={result['score']:.3f}, "
              f"inliers={result['inliers']}, good={result['good_matches']}, "
              f"valid={result['valid']}, error={result.get('error', 'None')}", 
              file=sys.stderr)
        
        if result['valid'] and result['score'] > best_score:
            best_score = result['score']
            best_result = result
            best_candidate = c

    # Decisión final basada en score normalizado
    match_found = (
        best_candidate is not None and 
        best_score >= CONFIG['min_confidence_score']
    )
    
    # Preparar respuesta
    response = {
        "match": match_found,
        "score": float(best_score),  # Asegurar que sea float para JSON
        "id": best_candidate["id"] if best_candidate else None,
    }
    
    # Incluir métricas adicionales para debugging
    if best_result:
        response["metrics"] = {
            "inliers": best_result['inliers'],
            "good_matches": best_result['good_matches'],
        }
    
    # Output como JSON
    print(json.dumps(response))


if __name__ == "__main__":
    main()