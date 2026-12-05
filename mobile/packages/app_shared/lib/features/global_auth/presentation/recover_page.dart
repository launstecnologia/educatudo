import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'global_auth_controller.dart';
import 'widgets/educa_auth_scaffold.dart';

class RecoverPage extends ConsumerStatefulWidget {
  const RecoverPage({super.key});

  @override
  ConsumerState<RecoverPage> createState() => _RecoverPageState();
}

class _RecoverPageState extends ConsumerState<RecoverPage> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  bool _loading = false;
  bool _sent = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _loading = true;
      _error = null;
    });
    final error = await ref
        .read(globalAuthControllerProvider.notifier)
        .recover(_email.text);
    if (!mounted) return;
    setState(() {
      _loading = false;
      _error = error;
      _sent = error == null;
    });
  }

  @override
  Widget build(BuildContext context) {
    return EducaAuthScaffold(
      title: 'Recuperar senha',
      subtitle: 'Enviaremos um link para redefinir a senha da sua conta.',
      showBack: true,
      children: [
        if (_sent) ...[
          const Icon(Icons.mark_email_read_outlined, size: 56),
          const SizedBox(height: 14),
          const Text(
            'Se o e-mail estiver cadastrado, você receberá as instruções em instantes.',
            key: Key('educaRecoverSent'),
            textAlign: TextAlign.center,
            style: TextStyle(fontSize: 15, height: 1.4),
          ),
          const SizedBox(height: 24),
          FilledButton(
            onPressed: () =>
                context.canPop() ? context.pop() : context.go('/login'),
            child: const Text('Voltar para o login'),
          ),
        ] else
          Form(
            key: _formKey,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (_error != null) EducaErrorBanner(_error!),
                TextFormField(
                  key: const Key('educaEmailField'),
                  controller: _email,
                  keyboardType: TextInputType.emailAddress,
                  onFieldSubmitted: (_) => _submit(),
                  decoration: const InputDecoration(
                    labelText: 'E-mail',
                    prefixIcon: Icon(Icons.mail_outline),
                  ),
                  validator: validateEmail,
                ),
                const SizedBox(height: 18),
                FilledButton(
                  key: const Key('educaRecoverButton'),
                  onPressed: _loading ? null : _submit,
                  child: _loading
                      ? const SizedBox.square(
                          dimension: 22,
                          child: CircularProgressIndicator(
                            strokeWidth: 2.4,
                            color: Colors.white,
                          ),
                        )
                      : const Text('Enviar link'),
                ),
              ],
            ),
          ),
      ],
    );
  }
}
