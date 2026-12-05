import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/product_theme.dart';
import '../domain/school_link_intent.dart';
import 'school_qr_scanner.dart';

/// Identificação da escola: código, link de convite ou QR Code.
class SchoolDiscoveryPage extends ConsumerStatefulWidget {
  const SchoolDiscoveryPage({super.key});

  @override
  ConsumerState<SchoolDiscoveryPage> createState() =>
      _SchoolDiscoveryPageState();
}

class _SchoolDiscoveryPageState extends ConsumerState<SchoolDiscoveryPage> {
  final _controller = TextEditingController();
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  void _continue(String raw) {
    final intent = SchoolLinkIntent.parse(raw);
    if (intent == null) {
      setState(
        () => _error = 'Código ou link inválido. Confira e tente de novo.',
      );
      return;
    }
    setState(() => _error = null);
    context.push(intent.location);
  }

  Future<void> _scan() async {
    final builder = ref.read(schoolQrScannerBuilderProvider);
    if (builder == null) return;
    final raw = await Navigator.of(context).push<String>(
      MaterialPageRoute(builder: (_) => SchoolQrScanPage(builder: builder)),
    );
    if (!mounted || raw == null) return;
    final intent = SchoolLinkIntent.parse(raw);
    if (intent == null) {
      setState(() => _error = 'Este QR Code não é de uma escola do App Educa.');
      return;
    }
    setState(() => _error = null);
    context.push(intent.location);
  }

  @override
  Widget build(BuildContext context) {
    final canScan = ref.watch(schoolQrScannerBuilderProvider) != null;
    final primary = ProductTheme.appEduca.primary;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Vincular escola'),
        leading: BackButton(
          onPressed: () =>
              context.canPop() ? context.pop() : context.go('/welcome'),
        ),
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            Text(
              'Qual é a escola?',
              style: Theme.of(
                context,
              ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
            ),
            const SizedBox(height: 8),
            const Text(
              'Informe o código ou leia o QR Code. Em seguida use o CPF e a '
              'senha que você já tem no portal da família — sem criar conta nova.',
              style: TextStyle(fontSize: 15, height: 1.4),
            ),
            const SizedBox(height: 24),
            TextField(
              key: const Key('schoolCodeField'),
              controller: _controller,
              textInputAction: TextInputAction.go,
              autocorrect: false,
              onSubmitted: _continue,
              decoration: InputDecoration(
                labelText: 'Código da escola ou link',
                prefixIcon: const Icon(Icons.school_outlined),
                errorText: _error,
              ),
            ),
            const SizedBox(height: 16),
            FilledButton(
              key: const Key('schoolCodeContinue'),
              style: FilledButton.styleFrom(backgroundColor: primary),
              onPressed: () => _continue(_controller.text),
              child: const Text('Continuar'),
            ),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              key: const Key('schoolScanButton'),
              style: OutlinedButton.styleFrom(
                minimumSize: const Size.fromHeight(54),
                shape: RoundedRectangleBorder(
                  borderRadius: BorderRadius.circular(14),
                ),
              ),
              onPressed: canScan ? _scan : null,
              icon: const Icon(Icons.qr_code_scanner),
              label: Text(
                canScan ? 'Ler QR Code' : 'Leitor de QR indisponível aqui',
              ),
            ),
          ],
        ),
      ),
    );
  }
}
