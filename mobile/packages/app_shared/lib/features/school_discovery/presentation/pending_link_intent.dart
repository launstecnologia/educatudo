import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../domain/school_link_intent.dart';

/// Deep link de vínculo recebido antes do login. O router leva o responsável
/// à tela de vínculo depois que ele entrar.
final pendingLinkIntentProvider =
    NotifierProvider<PendingLinkIntentController, SchoolLinkIntent?>(
      PendingLinkIntentController.new,
    );

class PendingLinkIntentController extends Notifier<SchoolLinkIntent?> {
  @override
  SchoolLinkIntent? build() => null;

  void set(SchoolLinkIntent intent) => state = intent;
  void clear() => state = null;
}
