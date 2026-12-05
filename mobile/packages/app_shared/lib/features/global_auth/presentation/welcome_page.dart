import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/product_theme.dart';
import 'widgets/educa_auth_scaffold.dart';

class WelcomePage extends StatelessWidget {
  const WelcomePage({super.key});

  @override
  Widget build(BuildContext context) {
    const brand = ProductTheme.appEduca;
    return EducaAuthScaffold(
      title: 'App Educa',
      subtitle: 'Todas as escolas e todos os seus filhos em um só lugar.',
      children: [
        const _Highlight(
          icon: Icons.badge_outlined,
          text:
              'Já é responsável na escola? Use o CPF e a senha do portal — '
              'não precisa criar conta do zero.',
        ),
        const _Highlight(
          icon: Icons.qr_code_scanner_outlined,
          text: 'Escaneie o QR Code ou digite o código que a escola enviou.',
        ),
        const _Highlight(
          icon: Icons.family_restroom_outlined,
          text: 'Acompanhe notas, avisos, agenda e financeiro de cada filho.',
        ),
        const SizedBox(height: 28),
        FilledButton(
          key: const Key('welcomeSchoolEntryButton'),
          style: FilledButton.styleFrom(backgroundColor: brand.primary),
          onPressed: () => context.push('/escolas/descobrir'),
          child: const Text('Já tenho cadastro na escola'),
        ),
        const SizedBox(height: 12),
        OutlinedButton(
          key: const Key('welcomeLoginButton'),
          style: OutlinedButton.styleFrom(
            minimumSize: const Size.fromHeight(54),
            foregroundColor: brand.primary,
            side: BorderSide(color: brand.primary),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(14),
            ),
          ),
          onPressed: () => context.push('/login'),
          child: const Text('Já tenho conta App Educa'),
        ),
        const SizedBox(height: 8),
        TextButton(
          key: const Key('welcomeRegisterButton'),
          onPressed: () => context.push('/register'),
          child: const Text('Criar conta App Educa'),
        ),
      ],
    );
  }
}

class _Highlight extends StatelessWidget {
  const _Highlight({required this.icon, required this.text});

  final IconData icon;
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 14),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Container(
          padding: const EdgeInsets.all(10),
          decoration: BoxDecoration(
            color: ProductTheme.appEduca.primary.withValues(alpha: 0.1),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Icon(icon, color: ProductTheme.appEduca.primary, size: 22),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Padding(
            padding: const EdgeInsets.only(top: 2),
            child: Text(
              text,
              style: const TextStyle(fontSize: 15, height: 1.35),
            ),
          ),
        ),
      ],
    ),
  );
}
