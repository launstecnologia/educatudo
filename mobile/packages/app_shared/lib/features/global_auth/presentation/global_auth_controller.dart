import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/active_vinculo.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/storage/global_token_storage.dart';
import '../../students/presentation/selected_student_controller.dart';
import '../../vinculos/presentation/educa_selection_store.dart';
import '../../vinculos/presentation/school_scope_reset.dart';
import '../data/global_auth_repository.dart';
import '../domain/global_user.dart';

final globalAuthControllerProvider =
    AsyncNotifierProvider<GlobalAuthController, GlobalUser?>(
      GlobalAuthController.new,
    );

/// Sessão da conta global. As telas recebem `String?` de erro (nulo = sucesso)
/// e cuidam do próprio loading, para o router não reagir a cada tentativa.
class GlobalAuthController extends AsyncNotifier<GlobalUser?> {
  @override
  Future<GlobalUser?> build() async {
    ref.listen(globalSessionExpiredProvider, (_, _) => _handleExpired());
    // Keychain/API lentos não podem segurar a splash para sempre.
    try {
      return await _restaurarSessao().timeout(const Duration(seconds: 5));
    } catch (_) {
      return null;
    }
  }

  Future<GlobalUser?> _restaurarSessao() async {
    final tokens = ref.read(globalTokenStorageProvider);
    final access = await tokens.readAccess();
    final refresh = await tokens.readRefresh();
    if ((access == null || access.isEmpty) &&
        (refresh == null || refresh.isEmpty)) {
      return null;
    }
    try {
      return await ref.read(globalAuthRepositoryProvider).me();
    } on ApiException catch (error) {
      // 401 já passou pelo refresh no interceptor; aqui a sessão morreu.
      if (error.isUnauthorized) await _wipeStorage();
      return null;
    }
  }

  Future<String?> login(String email, String password) => _authenticate(
    () => ref.read(globalAuthRepositoryProvider).login(email, password),
  );

  /// Entrada pelo cadastro da escola (CPF + senha). Após sucesso a sessão
  /// global fica aberta e o contexto de vínculos pode ser recarregado.
  Future<String?> loginWithSchool({
    required String code,
    required String cpf,
    required String password,
    String? email,
  }) => _authenticate(
    () => ref
        .read(globalAuthRepositoryProvider)
        .loginWithSchool(
          code: code,
          cpf: cpf,
          password: password,
          email: email,
        ),
  );

  /// Entrada pelo convite (QR/link/código): cria sessão e vínculo sem cadastro.
  Future<String?> loginWithInvite({
    required String inviteToken,
    String? email,
  }) => _authenticate(
    () => ref
        .read(globalAuthRepositoryProvider)
        .loginWithInvite(inviteToken: inviteToken, email: email),
  );

  /// Retorna `null` com sessão aberta, ou [verificationRequired] quando a conta
  /// foi criada mas o servidor pede confirmação de e-mail.
  Future<String?> register({
    required String name,
    required String email,
    required String password,
  }) => _authenticate(
    () => ref
        .read(globalAuthRepositoryProvider)
        .register(name: name, email: email, password: password),
  );

  static const verificationRequired = 'verification_required';

  Future<String?> recover(String email) async {
    try {
      await ref.read(globalAuthRepositoryProvider).recover(email);
      return null;
    } on ApiException catch (error) {
      return error.message;
    }
  }

  Future<void> logout() async {
    final tokens = ref.read(globalTokenStorageProvider);
    final refresh = await tokens.readRefresh();
    // Não bloqueia a UI se o servidor estiver fora.
    await ref.read(globalAuthRepositoryProvider).logout(refresh);
    await _wipeLocal();
    state = const AsyncData(null);
  }

  Future<String?> _authenticate(
    Future<GlobalAuthResult> Function() call,
  ) async {
    try {
      final result = await call();
      if (!result.hasSession) return verificationRequired;
      await ref
          .read(globalTokenStorageProvider)
          .writePair(access: result.accessToken!, refresh: result.refreshToken);
      final user =
          result.user ?? await ref.read(globalAuthRepositoryProvider).me();
      state = AsyncData(user);
      return null;
    } on ApiException catch (error) {
      return error.message;
    }
  }

  Future<void> _handleExpired() async {
    await _wipeLocal();
    if (state.value != null) state = const AsyncData(null);
  }

  /// Seguro dentro de `build`: só toca disco, não outros providers.
  Future<void> _wipeStorage() async {
    await ref.read(globalTokenStorageProvider).clear();
    await ref.read(educaSelectionStoreProvider).clear();
  }

  Future<void> _wipeLocal() async {
    await _wipeStorage();
    ref.read(activeVinculoIdProvider.notifier).set(null);
    ref.read(selectedStudentProvider.notifier).clear();
    resetSchoolScopedProviders(ref);
  }
}
