import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/product_theme.dart';
import '../../auth/presentation/session_controller.dart';
import '../../students/domain/student.dart';
import '../../students/presentation/student_avatar.dart';
import '../domain/vinculo.dart';
import 'educa_context_controller.dart';
import 'widgets/school_logo_avatar.dart';

/// Meus filhos e escolas (contexto global: mantém a marca App Educa).
/// Substitui o seletor de aluno do white label no App Educa.
class MeusFilhosPage extends ConsumerWidget {
  const MeusFilhosPage({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final educa = ref.watch(educaContextProvider);
    final parent = ref.watch(sessionControllerProvider).value;
    final brand = ProductTheme.appEduca;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Meus filhos'),
        actions: [
          IconButton(
            key: const Key('meusFilhosLogout'),
            tooltip: 'Sair',
            icon: const Icon(Icons.logout),
            onPressed: () =>
                ref.read(sessionControllerProvider.notifier).logout(),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        key: const Key('linkSchoolFab'),
        backgroundColor: brand.primary,
        foregroundColor: Colors.white,
        onPressed: () => context.push('/escolas/descobrir'),
        icon: const Icon(Icons.add),
        label: const Text('Vincular escola'),
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.read(educaContextProvider.notifier).reload(),
        child: educa.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(24),
            children: [
              const SizedBox(height: 60),
              const Icon(Icons.cloud_off_outlined, size: 56),
              const SizedBox(height: 16),
              const Text(
                'Não foi possível carregar suas escolas.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              FilledButton.tonal(
                onPressed: () => ref.invalidate(educaContextProvider),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (data) => data.vinculos.isEmpty
              ? _Empty(name: parent?.name)
              : ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
                  children: [
                    if (parent != null)
                      Padding(
                        padding: const EdgeInsets.fromLTRB(4, 0, 4, 12),
                        child: Text(
                          'Olá, ${parent.name.split(' ').first}! Escolha quem acompanhar.',
                          style: const TextStyle(fontSize: 15),
                        ),
                      ),
                    for (final vinculo in data.vinculos)
                      _SchoolSection(
                        vinculo: vinculo,
                        activeStudentId: vinculo.id == data.activeVinculoId
                            ? data.activeStudentId
                            : null,
                        onSelect: (student) async {
                          await ref
                              .read(educaContextProvider.notifier)
                              .select(vinculo.id, student);
                          if (context.mounted) context.go('/home');
                        },
                      ),
                  ],
                ),
        ),
      ),
    );
  }
}

class _SchoolSection extends StatelessWidget {
  const _SchoolSection({
    required this.vinculo,
    required this.activeStudentId,
    required this.onSelect,
  });

  final Vinculo vinculo;
  final int? activeStudentId;
  final ValueChanged<Student> onSelect;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 14),
    child: Card(
      key: Key('schoolSection_${vinculo.id}'),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                SchoolLogoAvatar(school: vinculo.school, size: 44),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    vinculo.school.name,
                    style: const TextStyle(
                      fontSize: 17,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            if (vinculo.students.isEmpty)
              const Padding(
                padding: EdgeInsets.symmetric(vertical: 8),
                child: Text('Nenhum aluno vinculado a você nesta escola.'),
              )
            else
              for (final student in vinculo.students)
                ListTile(
                  key: Key('student_${vinculo.id}_${student.id}'),
                  contentPadding: EdgeInsets.zero,
                  leading: StudentAvatar(student: student, radius: 22),
                  title: Text(student.name),
                  subtitle: student.classLabel.isEmpty
                      ? null
                      : Text(student.classLabel),
                  trailing: student.id == activeStudentId
                      ? const Chip(label: Text('Atual'))
                      : const Icon(Icons.chevron_right),
                  onTap: () => onSelect(student),
                ),
          ],
        ),
      ),
    ),
  );
}

class _Empty extends StatelessWidget {
  const _Empty({this.name});

  final String? name;

  @override
  Widget build(BuildContext context) => ListView(
    physics: const AlwaysScrollableScrollPhysics(),
    padding: const EdgeInsets.all(32),
    children: [
      const SizedBox(height: 48),
      const Icon(Icons.school_outlined, size: 72),
      const SizedBox(height: 16),
      Text(
        name == null ? 'Vamos começar!' : 'Olá, ${name!.split(' ').first}!',
        textAlign: TextAlign.center,
        style: Theme.of(
          context,
        ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800),
      ),
      const SizedBox(height: 8),
      const Text(
        'Você ainda não vinculou nenhuma escola. Use o código, o link de '
        'convite ou o QR Code que a escola enviou.',
        textAlign: TextAlign.center,
        style: TextStyle(fontSize: 15, height: 1.4),
      ),
      const SizedBox(height: 24),
      FilledButton(
        key: const Key('emptyLinkSchool'),
        onPressed: () => context.push('/escolas/descobrir'),
        child: const Text('Vincular minha primeira escola'),
      ),
    ],
  );
}
