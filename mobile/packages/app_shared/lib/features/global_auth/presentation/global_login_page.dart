import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'global_auth_controller.dart';
import 'widgets/educa_auth_scaffold.dart';

/// Login da conta global (e-mail + senha). Não confundir com o login CPF do
/// white label (`LoginPage`).
class GlobalLoginPage extends ConsumerStatefulWidget {
  const GlobalLoginPage({super.key});

  @override
  ConsumerState<GlobalLoginPage> createState() => _GlobalLoginPageState();
}

class _GlobalLoginPageState extends ConsumerState<GlobalLoginPage> {
  final _formKey = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _hide = true;
  bool _loading = false;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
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
        .login(_email.text, _password.text);
    if (!mounted) return;
    setState(() {
      _loading = false;
      _error = error;
    });
  }

  @override
  Widget build(BuildContext context) {
    // Sessão aberta + contexto ainda carregando: mantém o spinner até o router mover.
    final busy =
        _loading || ref.watch(globalAuthControllerProvider).value != null;
    return EducaAuthScaffold(
      title: 'Entrar',
      subtitle: 'Acesse com o e-mail da sua conta App Educa.',
      showBack: true,
      children: [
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
                autofillHints: const [AutofillHints.email],
                textInputAction: TextInputAction.next,
                decoration: const InputDecoration(
                  labelText: 'E-mail',
                  prefixIcon: Icon(Icons.mail_outline),
                ),
                validator: validateEmail,
              ),
              const SizedBox(height: 14),
              TextFormField(
                key: const Key('educaPasswordField'),
                controller: _password,
                obscureText: _hide,
                autofillHints: const [AutofillHints.password],
                onFieldSubmitted: (_) => _submit(),
                decoration: InputDecoration(
                  labelText: 'Senha',
                  prefixIcon: const Icon(Icons.lock_outline),
                  suffixIcon: IconButton(
                    tooltip: _hide ? 'Mostrar senha' : 'Ocultar senha',
                    icon: Icon(
                      _hide
                          ? Icons.visibility_outlined
                          : Icons.visibility_off_outlined,
                    ),
                    onPressed: () => setState(() => _hide = !_hide),
                  ),
                ),
                validator: (value) => (value == null || value.isEmpty)
                    ? 'Informe a senha.'
                    : null,
              ),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton(
                  key: const Key('educaRecoverLink'),
                  onPressed: busy ? null : () => context.push('/recover'),
                  child: const Text('Esqueci minha senha'),
                ),
              ),
              const SizedBox(height: 6),
              FilledButton(
                key: const Key('educaLoginButton'),
                onPressed: busy ? null : _submit,
                child: busy
                    ? const SizedBox.square(
                        dimension: 22,
                        child: CircularProgressIndicator(
                          strokeWidth: 2.4,
                          color: Colors.white,
                        ),
                      )
                    : const Text('Entrar'),
              ),
              const SizedBox(height: 10),
              TextButton(
                onPressed: busy
                    ? null
                    : () => context.pushReplacement('/register'),
                child: const Text('Não tenho conta. Criar agora'),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
