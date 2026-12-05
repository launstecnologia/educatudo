import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/config/product_config.dart';

/// Último vínculo/aluno escolhido. Não é segredo, então fica em
/// SharedPreferences com o prefixo do produto (`appeduca_last_*`).
class EducaSelection {
  const EducaSelection({required this.vinculoId, this.studentId});

  final String vinculoId;
  final int? studentId;
}

abstract interface class EducaSelectionStore {
  Future<EducaSelection?> read();
  Future<void> write(EducaSelection selection);
  Future<void> clear();
}

class PrefsEducaSelectionStore implements EducaSelectionStore {
  const PrefsEducaSelectionStore(this._product);

  final ProductConfig _product;

  @override
  Future<EducaSelection?> read() async {
    final prefs = await SharedPreferences.getInstance();
    final vinculo = prefs.getString(_product.lastVinculoKey);
    if (vinculo == null || vinculo.isEmpty) return null;
    return EducaSelection(
      vinculoId: vinculo,
      studentId: prefs.getInt(_product.lastStudentKey),
    );
  }

  @override
  Future<void> write(EducaSelection selection) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_product.lastVinculoKey, selection.vinculoId);
    final student = selection.studentId;
    if (student == null) {
      await prefs.remove(_product.lastStudentKey);
    } else {
      await prefs.setInt(_product.lastStudentKey, student);
    }
  }

  @override
  Future<void> clear() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_product.lastVinculoKey);
    await prefs.remove(_product.lastStudentKey);
  }
}

final educaSelectionStoreProvider = Provider<EducaSelectionStore>(
  (ref) => PrefsEducaSelectionStore(ref.read(productConfigProvider)),
);
