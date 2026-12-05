import 'package:flutter_riverpod/flutter_riverpod.dart';

/// Vínculo (UUID) ativo no App Educa. Enviado como `X-Vinculo` nas rotas
/// `/api/app/v1/escola/...`. Sempre nulo no white label.
final activeVinculoIdProvider =
    NotifierProvider<ActiveVinculoController, String?>(
      ActiveVinculoController.new,
    );

class ActiveVinculoController extends Notifier<String?> {
  @override
  String? build() => null;

  void set(String? vinculoId) => state = vinculoId;
}

/// Incrementa quando o refresh falha de vez (sessão global morreu).
/// O controller de auth global escuta e faz o logout.
final globalSessionExpiredProvider =
    NotifierProvider<GlobalSessionExpiredSignal, int>(
      GlobalSessionExpiredSignal.new,
    );

class GlobalSessionExpiredSignal extends Notifier<int> {
  @override
  int build() => 0;

  void notifyExpired() => state++;
}
