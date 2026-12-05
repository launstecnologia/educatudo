import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/config/product_config.dart';
import '../../../core/network/active_vinculo.dart';
import '../../../core/theme/school_palette.dart';
import '../../global_auth/presentation/global_auth_controller.dart';
import '../../students/domain/student.dart';
import '../../students/presentation/selected_student_controller.dart';
import '../data/vinculos_repository.dart';
import '../domain/vinculo.dart';
import 'educa_selection_store.dart';
import 'school_scope_reset.dart';

class EducaContext {
  const EducaContext({
    this.vinculos = const [],
    this.activeVinculoId,
    this.activeStudentId,
  });

  final List<Vinculo> vinculos;
  final String? activeVinculoId;
  final int? activeStudentId;

  Vinculo? get activeVinculo {
    for (final vinculo in vinculos) {
      if (vinculo.id == activeVinculoId) return vinculo;
    }
    return null;
  }

  Student? get activeStudent {
    final vinculo = activeVinculo;
    if (vinculo == null) return null;
    for (final student in vinculo.students) {
      if (student.id == activeStudentId) return student;
    }
    return null;
  }

  bool get hasActiveStudent => activeStudent != null;
}

final educaContextProvider =
    AsyncNotifierProvider<EducaContextController, EducaContext>(
      EducaContextController.new,
    );

/// Vínculos da conta + escola/aluno ativos.
///
/// Ao escolher: persiste a seleção, seta o `X-Vinculo`, limpa o cache acadêmico
/// se a escola mudou e entrega o aluno ao `selectedStudentProvider`, que é o
/// que as telas compartilhadas já leem.
class EducaContextController extends AsyncNotifier<EducaContext> {
  @override
  Future<EducaContext> build() async {
    try {
      return await _carregar().timeout(const Duration(seconds: 5));
    } catch (_) {
      _scheduleApply(null, null);
      return const EducaContext();
    }
  }

  Future<EducaContext> _carregar() async {
    final user = await ref.watch(globalAuthControllerProvider.future);
    if (user == null) {
      _scheduleApply(null, null);
      return const EducaContext();
    }
    final vinculos = await ref.read(vinculosRepositoryProvider).list();
    final stored = await ref.read(educaSelectionStoreProvider).read();
    final result = _resolve(vinculos, stored);
    _scheduleApply(result.activeVinculo, result.activeStudent);
    return result;
  }

  /// Restaura o último aluno; sem histórico válido, só auto-seleciona quando há
  /// exatamente uma escola com um aluno (nenhuma escolha a fazer).
  EducaContext _resolve(List<Vinculo> vinculos, EducaSelection? stored) {
    if (stored != null) {
      for (final vinculo in vinculos) {
        if (vinculo.id != stored.vinculoId) continue;
        for (final student in vinculo.students) {
          if (student.id == stored.studentId) {
            return EducaContext(
              vinculos: vinculos,
              activeVinculoId: vinculo.id,
              activeStudentId: student.id,
            );
          }
        }
      }
    }
    if (vinculos.length == 1 && vinculos.first.students.length == 1) {
      return EducaContext(
        vinculos: vinculos,
        activeVinculoId: vinculos.first.id,
        activeStudentId: vinculos.first.students.first.id,
      );
    }
    return EducaContext(vinculos: vinculos);
  }

  // Provider não pode alterar outros durante `build`; aplica logo depois.
  void _scheduleApply(Vinculo? vinculo, Student? student) {
    Future.microtask(() {
      if (!ref.mounted) return;
      _apply(vinculo?.id, student);
    });
  }

  void _apply(String? vinculoId, Student? student) {
    final previous = ref.read(activeVinculoIdProvider);
    ref.read(activeVinculoIdProvider.notifier).set(vinculoId);
    if (previous != vinculoId) resetSchoolScopedProviders(ref);
    final selected = ref.read(selectedStudentProvider.notifier);
    if (student == null) {
      selected.clear();
    } else {
      selected.select(student);
    }
  }

  /// Escolha explícita do responsável (Meus filhos ou switchers).
  Future<void> select(String vinculoId, Student student) async {
    final current = state.value;
    if (current == null) return;
    state = AsyncData(
      EducaContext(
        vinculos: current.vinculos,
        activeVinculoId: vinculoId,
        activeStudentId: student.id,
      ),
    );
    _apply(vinculoId, student);
    await ref
        .read(educaSelectionStoreProvider)
        .write(EducaSelection(vinculoId: vinculoId, studentId: student.id));
  }

  /// Recarrega vínculos (ex.: após vincular nova escola) mantendo a seleção.
  Future<void> reload() async {
    ref.invalidateSelf();
    await future;
  }
}

/// Tema e módulos da escola ativa. Falha de rede cai no tema do vínculo.
final schoolRemoteContextProvider = FutureProvider<SchoolContextInfo?>((
  ref,
) async {
  final vinculoId = ref.watch(activeVinculoIdProvider);
  if (vinculoId == null) return null;
  try {
    return await ref.read(vinculosRepositoryProvider).schoolContext();
  } catch (_) {
    return null;
  }
});

/// Módulos liberados para a escola ativa (vazio = ainda sem informação).
final schoolFeaturesProvider = Provider<Set<String>>(
  (ref) => ref.watch(schoolRemoteContextProvider).value?.features ?? const {},
);

/// Paleta da escola ativa. Nula em contexto global ou no white label.
final activeSchoolPaletteProvider = Provider<SchoolPalette?>((ref) {
  if (!ref.watch(productConfigProvider).isEduca) return null;
  final context = ref.watch(educaContextProvider).value;
  final active = context?.activeVinculo;
  if (active == null) return null;
  final remote = ref.watch(schoolRemoteContextProvider).value?.palette;
  return remote ?? active.school.palette;
});

/// `ThemeData` com as cores da escola; nulo = manter o tema do produto.
final schoolThemeDataProvider = Provider<ThemeData?>((ref) {
  final palette = ref.watch(activeSchoolPaletteProvider);
  if (palette == null) return null;
  return palette.applyTo(ref.watch(productConfigProvider).theme).light;
});
