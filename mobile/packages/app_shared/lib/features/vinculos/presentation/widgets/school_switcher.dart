import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../domain/vinculo.dart';
import '../educa_context_controller.dart';
import 'school_logo_avatar.dart';

/// Escola ativa + sheet para trocar. Ao trocar, escolhe o primeiro aluno da
/// escola (o `StudentSwitcher` ajusta depois).
class SchoolSwitcher extends ConsumerWidget {
  const SchoolSwitcher({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final context0 = ref.watch(educaContextProvider).value;
    final active = context0?.activeVinculo;
    if (context0 == null || context0.vinculos.isEmpty) {
      return const SizedBox.shrink();
    }
    return Card(
      child: ListTile(
        key: const Key('schoolSwitcher'),
        leading: active == null
            ? const Icon(Icons.school_outlined)
            : SchoolLogoAvatar(school: active.school, size: 40),
        title: Text(active?.school.name ?? 'Escolher escola'),
        subtitle: Text(
          context0.vinculos.length > 1
              ? 'Toque para trocar de escola'
              : 'Escola vinculada',
        ),
        trailing: context0.vinculos.length > 1
            ? const Icon(Icons.unfold_more)
            : null,
        onTap: context0.vinculos.length > 1
            ? () => _open(context, ref, context0.vinculos, active?.id)
            : null,
      ),
    );
  }

  Future<void> _open(
    BuildContext context,
    WidgetRef ref,
    List<Vinculo> vinculos,
    String? activeId,
  ) async {
    final picked = await showModalBottomSheet<Vinculo>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          children: [
            for (final vinculo in vinculos)
              ListTile(
                leading: SchoolLogoAvatar(school: vinculo.school, size: 40),
                title: Text(vinculo.school.name),
                subtitle: Text(
                  '${vinculo.students.length} '
                  '${vinculo.students.length == 1 ? 'aluno' : 'alunos'}',
                ),
                trailing: vinculo.id == activeId
                    ? const Icon(Icons.check_circle)
                    : null,
                onTap: () => Navigator.pop(sheetContext, vinculo),
              ),
          ],
        ),
      ),
    );
    if (picked == null || picked.id == activeId || picked.students.isEmpty) {
      return;
    }
    await ref
        .read(educaContextProvider.notifier)
        .select(picked.id, picked.students.first);
  }
}
