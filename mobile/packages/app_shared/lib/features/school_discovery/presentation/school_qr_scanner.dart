import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Constrói a câmera de QR Code. Chame [onDetected] com o texto lido.
typedef SchoolQrScannerBuilder =
    Widget Function(BuildContext context, ValueChanged<String> onDetected);

/// O app Educa injeta uma implementação com `mobile_scanner`. Sem ela
/// (testes, outras plataformas) a descoberta funciona só com código/link.
final schoolQrScannerBuilderProvider = Provider<SchoolQrScannerBuilder?>(
  (_) => null,
);

/// Página cheia com a câmera; devolve o texto do primeiro QR lido.
class SchoolQrScanPage extends StatefulWidget {
  const SchoolQrScanPage({required this.builder, super.key});

  final SchoolQrScannerBuilder builder;

  @override
  State<SchoolQrScanPage> createState() => _SchoolQrScanPageState();
}

class _SchoolQrScanPageState extends State<SchoolQrScanPage> {
  bool _done = false;

  void _onDetected(String raw) {
    if (_done || !mounted) return;
    _done = true;
    Navigator.of(context).pop(raw);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    backgroundColor: Colors.black,
    appBar: AppBar(
      backgroundColor: Colors.black,
      foregroundColor: Colors.white,
      title: const Text(
        'Ler QR Code da escola',
        style: TextStyle(color: Colors.white, fontSize: 18),
      ),
    ),
    body: widget.builder(context, _onDetected),
  );
}
