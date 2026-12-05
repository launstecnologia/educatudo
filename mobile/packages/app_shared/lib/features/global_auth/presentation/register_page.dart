import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'global_auth_controller.dart';
import 'widgets/educa_auth_scaffold.dart';

class RegisterPage extends ConsumerStatefulWidget {
  const RegisterPage({super.key});

  @override
  ConsumerState<RegisterPage> createState() => _RegisterPageState();
}

class _RegisterPageState extends ConsumerState<RegisterPage> {
  final _formKey = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _hide = true;
  bool _accepted = false;
  bool _loading = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    if (!_accepted) {
      setState(
        () => _error = 'Aceite os termos de uso e a política de privacidade.',
      );
      return;
    }
    setState(() {
      _loading = true;
      _error = null;
    });
    final result = await ref
        .read(globalAuthControllerProvider.notifier)
        .register(
          name: _name.text,
          email: _email.text,
          password: _password.text,
        );
    if (!mounted) return;
    if (result == GlobalAuthController.verificationRequired) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Conta criada. Confirme seu e-mail e depois entre.'),
        ),
      );
      context.pushReplacement('/login');
      return;
    }
    setState(() {
      _loading = false;
      _error = result;
    });
  }

  @override
  Widget build(BuildContext context) {
    final busy =
        _loading || ref.watch(globalAuthControllerProvider).value != null;
    return EducaAuthScaffold(
      title: 'Criar conta',
      subtitle: 'Uma conta para acompanhar todas as escolas dos seus filhos.',
      showBack: true,
      children: [
        Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (_error != null) EducaErrorBanner(_error!),
              TextFormField(
                key: const Key('educaNameField'),
                controller: _name,
                textCapitalization: TextCapitalization.words,
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.name],
                decoration: const InputDecoration(
                  labelText: 'Nome completo',
                  prefixIcon: Icon(Icons.person_outline),
                ),
                validator: (value) => (value == null || value.trim().length < 3)
                    ? 'Informe seu nome.'
                    : null,
              ),
              const SizedBox(height: 14),
              TextFormField(
                key: const Key('educaEmailField'),
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.email],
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
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.newPassword],
                decoration: InputDecoration(
                  labelText: 'Senha (mín. 8 caracteres)',
                  prefixIcon: const Icon(Icons.lock_outline),
                  suffixIcon: IconButton(
                    icon: Icon(
                      _hide
                          ? Icons.visibility_outlined
                          : Icons.visibility_off_outlined,
                    ),
                    onPressed: () => setState(() => _hide = !_hide),
                  ),
                ),
                validator: (value) => (value == null || value.length < 8)
                    ? 'A senha precisa ter ao menos 8 caracteres.'
                    : null,
              ),
              const SizedBox(height: 14),
              TextFormField(
                key: const Key('educaConfirmField'),
                controller: _confirm,
                obscureText: _hide,
                onFieldSubmitted: (_) => _submit(),
                decoration: const InputDecoration(
                  labelText: 'Confirmar senha',
                  prefixIcon: Icon(Icons.lock_outline),
                ),
                validator: (value) =>
                    value != _password.text ? 'As senhas não conferem.' : null,
              ),
              const SizedBox(height: 8),
              CheckboxListTile(
                key: const Key('educaTermsCheckbox'),
                contentPadding: EdgeInsets.zero,
                controlAffinity: ListTileControlAffinity.leading,
                value: _accepted,
                onChanged: (value) =>
                    setState(() => _accepted = value ?? false),
                title: const Text(
                  'Li e aceito os termos de uso e a política de privacidade do App Educa.',
                  style: TextStyle(fontSize: 13.5),
                ),
              ),
              const SizedBox(height: 10),
              FilledButton(
                key: const Key('educaRegisterButton'),
                onPressed: busy ? null : _submit,
                child: busy
                    ? const SizedBox.square(
                        dimension: 22,
                        child: CircularProgressIndicator(
                          strokeWidth: 2.4,
                          color: Colors.white,
                        ),
                      )
                    : const Text('Criar conta'),
              ),
              const SizedBox(height: 10),
              TextButton(
                onPressed: busy
                    ? null
                    : () => context.pushReplacement('/login'),
                child: const Text('Já tenho conta. Entrar'),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
