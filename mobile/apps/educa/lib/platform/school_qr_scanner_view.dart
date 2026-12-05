import 'package:flutter/material.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

/// Câmera de QR Code (mobile_scanner). Erro de câmera/permissão cai numa
/// mensagem; o responsável ainda pode digitar o código na tela anterior.
class SchoolQrScannerView extends StatefulWidget {
  const SchoolQrScannerView({required this.onDetected, super.key});

  final ValueChanged<String> onDetected;

  @override
  State<SchoolQrScannerView> createState() => _SchoolQrScannerViewState();
}

class _SchoolQrScannerViewState extends State<SchoolQrScannerView> {
  final _controller = MobileScannerController(
    formats: const [BarcodeFormat.qrCode],
    detectionSpeed: DetectionSpeed.noDuplicates,
  );

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Stack(
      fit: StackFit.expand,
      children: [
        MobileScanner(
          controller: _controller,
          onDetect: (capture) {
            for (final barcode in capture.barcodes) {
              final raw = barcode.rawValue;
              if (raw != null && raw.isNotEmpty) {
                widget.onDetected(raw);
                return;
              }
            }
          },
          errorBuilder: (context, error) => Center(
            child: Padding(
              padding: const EdgeInsets.all(32),
              child: Text(
                error.errorCode == MobileScannerErrorCode.permissionDenied
                    ? 'Permita o acesso à câmera nos ajustes do aparelho, ou volte e digite o código da escola.'
                    : 'Não foi possível abrir a câmera. Volte e digite o código da escola.',
                textAlign: TextAlign.center,
                style: const TextStyle(color: Colors.white, fontSize: 16),
              ),
            ),
          ),
        ),
        const Align(
          alignment: Alignment.bottomCenter,
          child: Padding(
            padding: EdgeInsets.only(bottom: 48),
            child: Text(
              'Aponte para o QR Code da escola',
              style: TextStyle(color: Colors.white, fontSize: 16),
            ),
          ),
        ),
      ],
    );
  }
}
