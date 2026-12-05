import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'educa_context_controller.dart';

/// Aplica o tema da escola ativa só ao conteúdo escolar (shell do app).
/// Telas globais (login, Meus filhos) ficam de fora e mantêm a marca App Educa.
/// No white label o provider é nulo e o filho passa direto.
class SchoolThemeScope extends ConsumerWidget {
  const SchoolThemeScope({required this.child, super.key});

  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final data = ref.watch(schoolThemeDataProvider);
    if (data == null) return child;
    return Theme(data: data, child: child);
  }
}
