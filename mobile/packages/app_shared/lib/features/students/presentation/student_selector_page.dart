import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../auth/presentation/session_controller.dart';
import '../data/students_repository.dart';
import '../domain/student.dart';
import 'selected_student_controller.dart';
import 'student_avatar.dart';

class StudentSelectorPage extends ConsumerStatefulWidget {
  const StudentSelectorPage({super.key});

  @override
  ConsumerState<StudentSelectorPage> createState() =>
      _StudentSelectorPageState();
}

class _StudentSelectorPageState extends ConsumerState<StudentSelectorPage> {
  @override
  void initState() {
    super.initState();
    Future.microtask(() {
      if (mounted) ref.invalidate(studentsProvider);
    });
  }

  void _select(BuildContext context, WidgetRef ref, Student student) {
    ref.read(selectedStudentProvider.notifier).select(student);
    context.go('/home');
  }

  @override
  Widget build(BuildContext context) {
    ref.listen(studentsProvider, (_, next) {
      final selected = ref.read(selectedStudentProvider);
      if (selected == null) return;
      next.whenData((items) {
        for (final item in items) {
          if (item.id == selected.id) {
            ref.read(selectedStudentProvider.notifier).select(item);
            break;
          }
        }
      });
    });
    final students = ref.watch(studentsProvider);
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: FamilyHeader(
        title: 'Selecione o aluno',
        subtitle: 'Escolha quem você vai acompanhar.',
        showBack: false,
        trailing: IconButton(
          tooltip: 'Sair',
          onPressed: () =>
              ref.read(sessionControllerProvider.notifier).logout(),
          icon: const Icon(Icons.logout, color: Colors.white),
        ),
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(studentsProvider.future),
        child: students.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (error, _) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(24),
            children: [
              const Icon(Icons.cloud_off_outlined, size: 56),
              const SizedBox(height: 16),
              const Text(
                'Nao foi possivel carregar os alunos.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              FilledButton.tonal(
                onPressed: () => ref.invalidate(studentsProvider),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (items) => items.isEmpty
              ? ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(24),
                  children: const [
                    Icon(Icons.person_search_outlined, size: 56),
                    SizedBox(height: 16),
                    Text(
                      'Nenhum aluno esta vinculado a este responsavel.',
                      textAlign: TextAlign.center,
                    ),
                  ],
                )
              : ListView.separated(
                  padding: const EdgeInsets.all(16),
                  itemCount: items.length,
                  separatorBuilder: (_, _) => const SizedBox(height: 8),
                  itemBuilder: (context, index) {
                    final student = items[index];
                    return Card(
                      child: ListTile(
                        contentPadding: const EdgeInsets.all(12),
                        leading: StudentAvatar(student: student, radius: 22),
                        title: Text(student.name),
                        subtitle: student.classLabel.isEmpty
                            ? null
                            : Text(student.classLabel),
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => _select(context, ref, student),
                      ),
                    );
                  },
                ),
        ),
      ),
    );
  }
}
