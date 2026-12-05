import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/config/product_config.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/push/push_service.dart';
import '../../../core/storage/token_storage.dart';
import '../data/auth_repository.dart';
import '../domain/parent.dart';
import '../../global_auth/presentation/global_auth_controller.dart';
import '../../students/presentation/selected_student_controller.dart';

final sessionControllerProvider =
    AsyncNotifierProvider<SessionController, Parent?>(SessionController.new);

class SessionController extends AsyncNotifier<Parent?> {
  @override
  Future<Parent?> build() async {
    // App Educa: o responsável vem da conta global (sem login CPF no tenant).
    if (_isEduca) {
      final user = await ref.watch(globalAuthControllerProvider.future);
      return user?.toParent();
    }
    final storage = ref.read(tokenStorageProvider);
    if (await storage.read() == null) return null;
    try {
      final parent = await ref.read(authRepositoryProvider).me();
      await ref.read(pushServiceProvider).registerForCurrentSession();
      return parent;
    } on ApiException catch (error) {
      if (error.isUnauthorized) {
        await ref.read(pushServiceProvider).unregister();
        await storage.clear();
        ref.read(selectedStudentProvider.notifier).clear();
      }
      return null;
    }
  }

  bool get _isEduca => ref.read(productConfigProvider).isEduca;

  Future<bool> login(String cpf, String password) async {
    ref.read(selectedStudentProvider.notifier).clear();
    state = const AsyncLoading();
    try {
      final result = await ref
          .read(authRepositoryProvider)
          .login(cpf, password);
      await ref.read(tokenStorageProvider).write(result.token);
      await ref.read(pushServiceProvider).registerForCurrentSession();
      state = AsyncData(result.parent);
      return true;
    } catch (error, stackTrace) {
      state = AsyncError(error, stackTrace);
      return false;
    }
  }

  Future<void> logout() async {
    if (_isEduca) {
      await ref.read(globalAuthControllerProvider.notifier).logout();
      return;
    }
    ref.read(selectedStudentProvider.notifier).clear();
    state = const AsyncData(null);
    await ref.read(pushServiceProvider).unregister();
    await ref.read(tokenStorageProvider).clear();
  }

  Future<Parent> updatePhoto(String path) async {
    final parent = await ref.read(authRepositoryProvider).uploadPhoto(path);
    state = AsyncData(parent);
    return parent;
  }
}
