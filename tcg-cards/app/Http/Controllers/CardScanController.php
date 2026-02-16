<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\CardImageMatcher;
use App\Services\OpenCVMatcher;
use Illuminate\Support\Facades\Storage;

class CardScanController extends Controller
{
    public function scan(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:5120',
        ]);

        // Guardar imagen subida
        $path = $request->file('image')->store('scans');

        $fullImagePath = storage_path('app/' . $path);

        // Generar hash
        $matcher = new CardImageMatcher();
        $hash = $matcher->generateHash($fullImagePath);

        // Buscar candidatos por hash
        $matches = $matcher->findMatches($hash, 8)->take(5);

        if ($matches->isEmpty()) {
            return response()->json([
                'message' => 'No se encontraron coincidencias'
            ], 404);
        }

        // Preparar candidatos para Python
        $candidates = $matches->map(fn ($m) => [
            'id'   => $m['printing']->id,
            'path' => storage_path('app/' . $m['printing']->image_path),
        ])->values()->toArray();

        // Confirmar con OpenCV
        $openCv = new OpenCVMatcher();
        $result = $openCv->match($fullImagePath, $candidates);

        if (!$result) {
            return response()->json([
                'message' => 'Error procesando imagen'
            ], 500);
        }

        // Resultado final
        return response()->json([
            'card_printing_id' => $result['id'],
            'confidence_score' => $result['score'],
        ]);
    }
}
