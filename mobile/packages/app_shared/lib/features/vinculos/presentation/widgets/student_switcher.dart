import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../students/presentation/student_avatar.dart';
import '../educa_context_controller.dart';

/// Alunos da escola ativa em linha; toque troca o aluno sem sair da escola.
class StudentSwitcher extends ConsumerWidget {
  const StudentSwitcher({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final educaContext = ref.watch(educaContextProvider).value;
    final active = educaContext?.activeVinculo;
    if (active == null || active.students.length < 2) {
      return const SizedBox.shrink();
    }
    return SizedBox(
      height: 84,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        itemCount: active.students.length,
        separatorBuilder: (_, _) => const SizedBox(width: 14),
        itemBuilder: (context, index) {
          final student = active.students[index];
          final selected = student.id == educaContext!.activeStudentId;
          return InkWell(
            key: Key('studentSwitcher_${student.id}'),
            borderRadius: BorderRadius.circular(12),
            onTap: () => ref
                .read(educaContextProvider.notifier)
                .select(active.id, student),
            child: SizedBox(
              width: 72,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  DecoratedBox(
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: selected
                            ? Theme.of(context).colorScheme.primary
                            : Colors.transparent,
                        width: 2.5,
                      ),
                    ),
                    child: Padding(
                      padding: const EdgeInsets.all(2),
                      child: StudentAvatar(student: student, radius: 22),
                    ),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    student.name.split(' ').first,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
