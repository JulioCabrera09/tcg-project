import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;

import 'package:image_picker/image_picker.dart';
import 'package:permission_handler/permission_handler.dart';

void main() {
  runApp(const TcgScannerApp());
}

class TcgScannerApp extends StatelessWidget {
  const TcgScannerApp({super.key});

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'TCG Scanner',
      theme: ThemeData(useMaterial3: true, colorSchemeSeed: Colors.blue),
      home: const HomeScreen(),
    );
  }
}

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  static const String defaultBaseUrl = 'http://192.x.x.x:8000'; // Poner la IP de la lap o compu
  final ValueNotifier<String> baseUrl = ValueNotifier<String>(defaultBaseUrl);

  @override
  void dispose() {
    baseUrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<String>(
      valueListenable: baseUrl,
      builder: (context, url, _) {
        return DefaultTabController(
          length: 2,
          child: Scaffold(
            appBar: AppBar(
              title: const Text('TCG Scanner (YGO)'),
              bottom: const TabBar(
                tabs: [
                  Tab(icon: Icon(Icons.search), text: 'Código'),
                  Tab(icon: Icon(Icons.camera_alt), text: 'Foto Inteligente'),
                ],
              ),
              actions: [
                IconButton(
                  icon: const Icon(Icons.settings),
                  onPressed: () async {
                    final newUrl = await showDialog<String>(
                      context: context,
                      builder: (_) => _BaseUrlDialog(initial: url),
                    );
                    if (newUrl != null && newUrl.trim().isNotEmpty) {
                      baseUrl.value = newUrl.trim();
                    }
                  },
                )
              ],
            ),
            body: TabBarView(
              children: [
                ManualTab(baseUrl: url),
                HybridImageTab(baseUrl: url),
              ],
            ),
          ),
        );
      },
    );
  }
}

class _BaseUrlDialog extends StatefulWidget {
  final String initial;
  const _BaseUrlDialog({required this.initial});

  @override
  State<_BaseUrlDialog> createState() => _BaseUrlDialogState();
}

class _BaseUrlDialogState extends State<_BaseUrlDialog> {
  late final TextEditingController _c;

  @override
  void initState() {
    super.initState();
    _c = TextEditingController(text: widget.initial);
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Backend Base URL'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          TextField(
            controller: _c,
            decoration: const InputDecoration(
              labelText: 'Ej: http://127.0.0.1:8000',
              hintText: 'http://127.0.0.1:8000',
            ),
          ),
          const SizedBox(height: 12),
          const Text(
            'Tip:\n'
            '• Con adb reverse: http://127.0.0.1:8000\n'
            '• Con IP local: http://192.168.x.x:8000',
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: const Text('Cancelar'),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(context, _c.text),
          child: const Text('Guardar'),
        ),
      ],
    );
  }
}

class ApiClient {
  final String baseUrl;
  ApiClient(this.baseUrl);

  Uri _u(String path) => Uri.parse('$baseUrl$path');

  Future<Map<String, dynamic>> identifyBySetCode({
    required String setCode,
    String game = 'ygo',
  }) async {
    final res = await http.post(
      _u('/api/cards/identify'),
      headers: {'Content-Type': 'application/json'},
      body: jsonEncode({
        'game': game,
        'set_code': setCode,
        'include_prices': true,
      }),
    );
    return _decodeJson(res);
  }

  Future<Map<String, dynamic>> identifyByPasscode({
    required String passcode,
    String game = 'ygo',
  }) async {
    final res = await http.post(
      _u('/api/cards/identify'),
      headers: {'Content-Type': 'application/json'},
      body: jsonEncode({
        'game': game,
        'passcode': passcode,
        'include_printings': true,
        'include_prices': false,
      }),
    );
    return _decodeJson(res);
  }

  /// API híbrida que usa OCR + Imagen automáticamente
  Future<Map<String, dynamic>> identifyByImageHybrid({
    required File image,
    String game = 'ygo',
    String mode = 'full',
  }) async {
    final req = http.MultipartRequest('POST', _u('/api/cards/identify-image'));
    req.fields['game'] = game;
    req.fields['mode'] = mode;
    req.files.add(await http.MultipartFile.fromPath('image', image.path));
    final streamed = await req.send();
    final res = await http.Response.fromStream(streamed);
    return _decodeJson(res);
  }

  Map<String, dynamic> _decodeJson(http.Response res) {
    final body = res.body;
    final dynamic decoded = jsonDecode(body);
    if (decoded is Map<String, dynamic>) return decoded;
    throw Exception('Respuesta no válida del servidor (${res.statusCode}).');
  }
}

class StatusBox extends StatelessWidget {
  final String text;
  final bool isError;
  const StatusBox({super.key, required this.text, this.isError = false});

  @override
  Widget build(BuildContext context) {
    if (text.trim().isEmpty) return const SizedBox.shrink();
    final cs = Theme.of(context).colorScheme;
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: isError ? cs.errorContainer : cs.surfaceContainerHighest,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Text(
        text,
        style: TextStyle(color: isError ? cs.onErrorContainer : cs.onSurfaceVariant),
      ),
    );
  }
}

class PrintingDetailsView extends StatelessWidget {
  final Map<String, dynamic> printing;
  const PrintingDetailsView({super.key, required this.printing});

  @override
  Widget build(BuildContext context) {
    final card = (printing['card'] as Map?)?.cast<String, dynamic>() ?? {};
    final set = (printing['set'] as Map?)?.cast<String, dynamic>() ?? {};
    final prices = (printing['prices'] as List?)?.cast<dynamic>() ?? [];

    return SingleChildScrollView(
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Imagen de la carta
          if (printing['image_url'] != null)
            Center(
              child: ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: Image.network(
                  printing['image_url'],
                  height: 320,
                  fit: BoxFit.contain,
                  errorBuilder: (_, __, ___) => const Icon(Icons.broken_image, size: 100),
                ),
              ),
            ),
          const SizedBox(height: 16),

          // Nombre de la carta
          Text(
            card['name'] ?? 'Sin nombre',
            style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 8),

          // Información de la impresión
          _InfoRow('Set', '${set['name'] ?? "-"} (${printing['set_code'] ?? "-"})'),
          _InfoRow('Rareza', printing['rarity'] ?? '-'),
          _InfoRow('Edición', printing['edition'] ?? '-'),
          _InfoRow('Idioma', printing['language'] ?? '-'),
          _InfoRow('Passcode', card['passcode']?.toString() ?? '-'),

          const SizedBox(height: 16),
          const Divider(),
          const SizedBox(height: 8),

          // Descripción
          if (card['description'] != null) ...[
            const Text('Descripción:', style: TextStyle(fontWeight: FontWeight.bold)),
            const SizedBox(height: 4),
            Text(card['description']),
            const SizedBox(height: 16),
          ],

          // ATK/DEF (si aplica)
          if (card['atk'] != null || card['def'] != null) ...[
            Row(
              children: [
                if (card['atk'] != null) _InfoChip('ATK', card['atk'].toString()),
                const SizedBox(width: 8),
                if (card['def'] != null) _InfoChip('DEF', card['def'].toString()),
              ],
            ),
            const SizedBox(height: 16),
          ],

          // Precios
          if (prices.isNotEmpty) ...[
            const Text('Precios:', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
            const SizedBox(height: 8),
            ...prices.map((p) {
              final priceMap = (p as Map).cast<String, dynamic>();
              return Card(
                child: ListTile(
                  leading: Icon(_iconForSource(priceMap['source'])),
                  title: Text(priceMap['source'] ?? 'Desconocido'),
                  subtitle: Text('Actualizado: ${priceMap['updated_at'] ?? "-"}'),
                  trailing: Text(
                    '\$${priceMap['price'] ?? "-"}',
                    style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 18),
                  ),
                ),
              );
            }).toList(),
          ] else
            const Text('No hay precios disponibles.'),
        ],
      ),
    );
  }

  IconData _iconForSource(String? source) {
    switch (source?.toLowerCase()) {
      case 'tcgplayer':
        return Icons.shopping_cart;
      case 'cardmarket':
        return Icons.store;
      default:
        return Icons.attach_money;
    }
  }
}

class _InfoRow extends StatelessWidget {
  final String label;
  final String value;
  const _InfoRow(this.label, this.value);

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        children: [
          SizedBox(
            width: 100,
            child: Text('$label:', style: const TextStyle(fontWeight: FontWeight.w500)),
          ),
          Expanded(child: Text(value)),
        ],
      ),
    );
  }
}

class _InfoChip extends StatelessWidget {
  final String label;
  final String value;
  const _InfoChip(this.label, this.value);

  @override
  Widget build(BuildContext context) {
    return Chip(
      label: Text('$label: $value'),
      backgroundColor: Theme.of(context).colorScheme.secondaryContainer,
    );
  }
}

/// TAB 1: MANUAL (Código)
class ManualTab extends StatefulWidget {
  final String baseUrl;
  const ManualTab({super.key, required this.baseUrl});

  @override
  State<ManualTab> createState() => _ManualTabState();
}

class _ManualTabState extends State<ManualTab> {
  late ApiClient api;
  final TextEditingController _controller = TextEditingController();

  bool loading = false;
  String status = '';
  bool isError = false;
  Map<String, dynamic>? printingResult;
  List<Map<String, dynamic>> candidates = [];

  @override
  void initState() {
    super.initState();
    api = ApiClient(widget.baseUrl);
  }

  @override
  void didUpdateWidget(covariant ManualTab oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.baseUrl != widget.baseUrl) {
      api = ApiClient(widget.baseUrl);
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _search() async {
    final input = _controller.text.trim();
    if (input.isEmpty) {
      setState(() {
        status = 'Escribe un código o passcode.';
        isError = true;
      });
      return;
    }

    setState(() {
      loading = true;
      status = 'Buscando...';
      isError = false;
      printingResult = null;
      candidates = [];
    });

    try {
      // Detectar si es passcode (8 dígitos) o set code
      final isPasscode = RegExp(r'^\d{8}$').hasMatch(input);

      if (isPasscode) {
        final json = await api.identifyByPasscode(passcode: input);
        _handleResponse(json);
      } else {
        final json = await api.identifyBySetCode(setCode: input);
        _handleResponse(json);
      }
    } catch (e) {
      setState(() {
        status = 'Error: $e';
        isError = true;
      });
    } finally {
      setState(() => loading = false);
    }
  }

  void _handleResponse(Map<String, dynamic> json) {
    if (json['found'] == true) {
      setState(() {
        printingResult = (json['printing'] as Map).cast<String, dynamic>();
        status = 'Carta encontrada';
        isError = false;
      });
    } else {
      final list = (json['candidates'] as List?)?.cast<dynamic>() ?? [];
      candidates = list.map((e) => (e as Map).cast<String, dynamic>()).toList();

      setState(() {
        status = json['message']?.toString() ?? 'Selecciona una opción.';
        isError = candidates.isEmpty;
      });
    }
  }

  Future<void> _selectCandidate(String setCode) async {
    setState(() {
      loading = true;
      status = 'Cargando detalles...';
      isError = false;
      printingResult = null;
    });

    try {
      final json = await api.identifyBySetCode(setCode: setCode);
      if (json['found'] == true) {
        setState(() {
          printingResult = (json['printing'] as Map).cast<String, dynamic>();
          status = 'Detalle cargado';
          isError = false;
          candidates = [];
        });
      } else {
        setState(() {
          status = 'No se pudo cargar el detalle.';
          isError = true;
        });
      }
    } catch (e) {
      setState(() {
        status = 'Error: $e';
        isError = true;
      });
    } finally {
      setState(() => loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(12),
      child: Column(
        children: [
          StatusBox(text: status, isError: isError),
          const SizedBox(height: 10),

          // Input
          TextField(
            controller: _controller,
            decoration: InputDecoration(
              labelText: 'Set Code o Passcode',
              hintText: 'Ej: DUDE-EN011 o 98894404',
              border: const OutlineInputBorder(),
              suffixIcon: IconButton(
                icon: const Icon(Icons.search),
                onPressed: loading ? null : _search,
              ),
            ),
            onSubmitted: (_) => _search(),
            enabled: !loading,
          ),

          const SizedBox(height: 10),

          // Resultados
          Expanded(
            child: Builder(
              builder: (_) {
                // Match directo
                if (printingResult != null) {
                  return PrintingDetailsView(printing: printingResult!);
                }

                // Candidatos
                if (candidates.isNotEmpty) {
                  return ListView(
                    children: [
                      const Text(
                        'Selecciona la edición correcta:',
                        style: TextStyle(fontWeight: FontWeight.bold),
                      ),
                      const SizedBox(height: 12),
                      ...candidates.map((c) {
                        final printing = (c['printing'] as Map?)?.cast<String, dynamic>() ?? {};
                        final card = (c['card'] as Map?)?.cast<String, dynamic>() ?? {};
                        final set = (c['set'] as Map?)?.cast<String, dynamic>() ?? {};

                        return Card(
                          child: ListTile(
                            leading: const Icon(Icons.style),
                            title: Text(card['name'] ?? 'Desconocido'),
                            subtitle: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('Set: ${printing['set_code'] ?? "-"}'),
                                Text('Rareza: ${printing['rarity'] ?? "-"}'),
                                Text('Idioma: ${printing['language'] ?? "-"}'),
                              ],
                            ),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => _selectCandidate(printing['set_code']?.toString() ?? ''),
                          ),
                        );
                      }).toList(),
                    ],
                  );
                }

                // Estado inicial
                return const Center(
                  child: Text(
                    'Ingresa un Set Code (Ej: DUDE-EN011)\n'
                    'o un Passcode de 8 dígitos (Ej: 98894404)',
                    textAlign: TextAlign.center,
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

/// TAB 2: FOTO INTELIGENTE (Híbrido OCR + Imagen)
class HybridImageTab extends StatefulWidget {
  final String baseUrl;
  const HybridImageTab({super.key, required this.baseUrl});

  @override
  State<HybridImageTab> createState() => _HybridImageTabState();
}

class _HybridImageTabState extends State<HybridImageTab> {
  late ApiClient api;
  final picker = ImagePicker();

  bool loading = false;
  String status = '';
  bool isError = false;
  File? lastPhoto;
  Map<String, dynamic>? printingResult;
  List<Map<String, dynamic>> candidates = [];
  Map<String, dynamic>? ocrData;

  @override
  void initState() {
    super.initState();
    api = ApiClient(widget.baseUrl);
  }

  @override
  void didUpdateWidget(covariant HybridImageTab oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.baseUrl != widget.baseUrl) {
      api = ApiClient(widget.baseUrl);
    }
  }

  Future<void> _ensurePermissions() async {
    final cam = await Permission.camera.request();
    if (!cam.isGranted) throw Exception('Permiso de cámara denegado.');
  }

  Future<void> _takePhotoAndIdentify() async {
    await _ensurePermissions();

    setState(() {
      loading = true;
      status = 'Tomando foto...';
      isError = false;
      printingResult = null;
      candidates = [];
      ocrData = null;
    });

    try {
      final x = await picker.pickImage(
        source: ImageSource.camera,
        imageQuality: 92,
        maxWidth: 2200,
      );
      
      if (x == null) {
        setState(() {
          status = 'Cancelado.';
          loading = false;
        });
        return;
      }

      final file = File(x.path);
      lastPhoto = file;

      setState(() => status = 'Analizando con OCR + Imagen...');

      final json = await api.identifyByImageHybrid(image: file, mode: 'full');

      // Guardar datos de OCR si existen
      if (json.containsKey('ocr_data')) {
        ocrData = (json['ocr_data'] as Map?)?.cast<String, dynamic>();
      }

      // Match directo
      if (json['found'] == true) {
        final matchType = json['match_type'] ?? 'unknown';
        final confidence = json['confidence'] ?? 0.0;
        final ocrAssisted = json['ocr_assisted'] ?? false;
        
        String statusMsg = 'Carta identificada';
        if (matchType == 'hybrid_setcode') {
          statusMsg = 'Match exacto por Set Code';
        } else if (ocrAssisted) {
          statusMsg = 'Identificada (OCR + Imagen, ${(confidence * 100).toInt()}%)';
        } else {
          statusMsg = 'Identificada por imagen (${(confidence * 100).toInt()}%)';
        }

        setState(() {
          printingResult = (json['printing'] as Map).cast<String, dynamic>();
          status = statusMsg;
          isError = false;
          candidates = [];
        });
        return;
      }

      // Candidatos
      final list = (json['candidates'] as List?)?.cast<dynamic>() ?? [];
      candidates = list.map((e) => (e as Map).cast<String, dynamic>()).toList();

      String message = json['message']?.toString() ?? 'Selecciona la carta correcta.';
      
      // Mostrar info de OCR si está disponible
      if (ocrData != null) {
        final detectedInfo = <String>[];
        if (ocrData!['card_name'] != null) {
          detectedInfo.add('Carta: ${ocrData!['card_name']}');
        }
        if (ocrData!['passcode'] != null) {
          detectedInfo.add('Passcode: ${ocrData!['passcode']}');
        }
        if (ocrData!['set_code'] != null) {
          detectedInfo.add('Set: ${ocrData!['set_code']}');
        }
        
        if (detectedInfo.isNotEmpty) {
          message = 'OCR detectó: ${detectedInfo.join(', ')}\n$message';
        }
      }

      setState(() {
        status = message;
        isError = candidates.isEmpty;
      });
      
    } catch (e) {
      setState(() {
        status = 'Error: $e';
        isError = true;
      });
    } finally {
      setState(() => loading = false);
    }
  }

  Future<void> _selectCandidate(String setCode) async {
    setState(() {
      loading = true;
      status = 'Cargando detalles...';
      isError = false;
      printingResult = null;
    });

    try {
      final json = await api.identifyBySetCode(setCode: setCode);
      if (json['found'] == true) {
        setState(() {
          printingResult = (json['printing'] as Map).cast<String, dynamic>();
          status = 'Detalle cargado';
          isError = false;
          candidates = [];
        });
      } else {
        setState(() {
          status = 'No se pudo cargar el detalle.';
          isError = true;
        });
      }
    } catch (e) {
      setState(() {
        status = 'Error: $e';
        isError = true;
      });
    } finally {
      setState(() => loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(12),
      child: Column(
        children: [
          StatusBox(text: status, isError: isError),
          const SizedBox(height: 10),

          FilledButton.icon(
            onPressed: loading ? null : _takePhotoAndIdentify,
            icon: const Icon(Icons.photo_camera),
            label: loading 
              ? const Text('Analizando...') 
              : const Text('Tomar foto + identificar'),
          ),

          const SizedBox(height: 10),

          // Foto tomada
          if (lastPhoto != null)
            ClipRRect(
              borderRadius: BorderRadius.circular(12),
              child: Image.file(lastPhoto!, height: 160, fit: BoxFit.cover),
            ),

          const SizedBox(height: 10),

          // Resultados
          Expanded(
            child: Builder(
              builder: (_) {
                // Match directo
                if (printingResult != null) {
                  return PrintingDetailsView(printing: printingResult!);
                }

                // Candidatos
                if (candidates.isNotEmpty) {
                  return ListView(
                    children: [
                      const Text(
                        'Posibles coincidencias detectadas',
                        style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16),
                      ),
                      const SizedBox(height: 6),
                      const Text(
                        'Selecciona la correcta según la rareza y edición:',
                      ),
                      const SizedBox(height: 12),

                      ...candidates.map((c) {
                        final printing = (c['printing'] as Map?)?.cast<String, dynamic>() ?? {};
                        final card = (c['card'] as Map?)?.cast<String, dynamic>() ?? {};
                        final set = (c['set'] as Map?)?.cast<String, dynamic>() ?? {};
                        final score = c['score'] ?? 0;
                        final distance = c['distance'];

                        return Card(
                          child: ListTile(
                            leading: const Icon(Icons.style),
                            title: Text(card['name'] ?? 'Carta desconocida'),
                            subtitle: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text('Set: ${printing['set_code'] ?? "-"}'),
                                Text('Rareza: ${printing['rarity'] ?? "-"}'),
                                Text('Idioma: ${printing['language'] ?? "-"}'),
                                if (score > 0)
                                  Text(
                                    'Confianza: ${_confidenceLabel(score)}',
                                    style: TextStyle(
                                      color: score >= 0.7 ? Colors.green : Colors.orange,
                                      fontWeight: FontWeight.w500,
                                    ),
                                  ),
                                if (distance != null)
                                  Text(
                                    'Similitud: ${_similarityFromDistance(distance)}',
                                    style: const TextStyle(fontSize: 12, color: Colors.grey),
                                  ),
                              ],
                            ),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => _selectCandidate(
                              printing['set_code']?.toString() ?? '',
                            ),
                          ),
                        );
                      }).toList(),
                    ],
                  );
                }

                // Estado inicial
                return const Center(
                  child: Padding(
                    padding: EdgeInsets.all(16.0),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.camera_alt, size: 64, color: Colors.grey),
                        SizedBox(height: 16),
                        Text(
                          'Toma una foto de la carta completa',
                          style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
                          textAlign: TextAlign.center,
                        ),
                        SizedBox(height: 8),
                        Text(
                          'El sistema detectará automáticamente:\n'
                          '• Nombre de la carta (parte superior)\n'
                          '• Passcode (esquina inferior izquierda)\n'
                          '• Set code (esquina inferior derecha)\n'
                          '\n'
                          'Tips para mejores resultados:\n'
                          '✓ Buena iluminación sin reflejos\n'
                          '✓ Carta completa en el encuadre\n'
                          '✓ Fondo plano y contrastante',
                          textAlign: TextAlign.center,
                          style: TextStyle(fontSize: 13, color: Colors.grey),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }

  String _confidenceLabel(num score) {
    // Score normalizado de 0.0 a 1.0
    if (score >= 0.85) return 'Muy alta';
    if (score >= 0.70) return 'Alta';
    if (score >= 0.50) return 'Media';
    return 'Baja';
  }

  String _similarityFromDistance(num distance) {
    // Convertir distancia hamming a porcentaje de similitud
    // Distancia 0 = 100% similar, distancia 64 = 0% similar
    if (distance <= 5) return 'Muy alta';
    if (distance <= 10) return 'Alta';
    if (distance <= 15) return 'Media';
    return 'Baja';
  }
}