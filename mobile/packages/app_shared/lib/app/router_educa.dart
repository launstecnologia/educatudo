import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/deeplink/deep_link_source.dart';
import '../features/auth/presentation/splash_page.dart';
import '../features/global_auth/presentation/global_auth_controller.dart';
import '../features/global_auth/presentation/global_login_page.dart';
import '../features/global_auth/presentation/recover_page.dart';
import '../features/global_auth/presentation/register_page.dart';
import '../features/global_auth/presentation/welcome_page.dart';
import '../features/school_discovery/domain/school_link_intent.dart';
import '../features/school_discovery/presentation/pending_link_intent.dart';
import '../features/school_discovery/presentation/school_discovery_page.dart';
import '../features/school_discovery/presentation/school_link_page.dart';
import '../features/vinculos/presentation/educa_context_controller.dart';
import '../features/vinculos/presentation/meus_filhos_page.dart';
import 'router.dart' show academicShellRoute;

const _publicPaths = {
  '/welcome',
  '/login',
  '/register',
  '/recover',
  '/escolas/descobrir',
  '/escolas/vincular',
};

bool _isPublicLocation(String location) {
  if (_publicPaths.contains(location)) return true;
  return location.startsWith('/escolas/vincular') ||
      location.startsWith('/vincular/');
}

/// Router do App Educa.
///
/// Diferente do white label, é criado uma única vez e reage a mudanças de
/// estado via `refreshListenable` — trocar de escola/aluno não pode voltar
/// para a splash.
///
/// Fluxo: splash → (sem conta) welcome/login/register/recover →
/// (com conta) home se há aluno restaurado, senão Meus filhos.
GoRouter buildEducaRouter(Ref ref) {
  final refresh = _RouterRefresh();
  ref.listen(globalAuthControllerProvider, (_, _) => refresh.ping());
  ref.listen(educaContextProvider, (_, _) => refresh.ping());
  ref.listen(splashMinDelayProvider, (_, _) => refresh.ping());
  ref.listen(splashTimeoutProvider, (_, _) => refresh.ping());
  ref.listen(pendingLinkIntentProvider, (_, _) => refresh.ping());

  String postAuthLocation() {
    final pending = ref.read(pendingLinkIntentProvider);
    if (pending != null) return pending.location;
    final context = ref.read(educaContextProvider).value;
    return (context?.hasActiveStudent ?? false) ? '/home' : '/students';
  }

  final router = GoRouter(
    initialLocation: '/splash',
    refreshListenable: refresh,
    redirect: (_, state) {
      final location = state.matchedLocation;
      final auth = ref.read(globalAuthControllerProvider);
      final educa = ref.read(educaContextProvider);
      final authenticated = auth.value != null;
      final splashTimedOut = !ref.read(splashTimeoutProvider).isLoading;

      if (location == '/splash') {
        final waitingAuthOrDelay =
            auth.isLoading || ref.read(splashMinDelayProvider).isLoading;
        if (waitingAuthOrDelay && !splashTimedOut) {
          return null;
        }
        if (!authenticated) return '/welcome';
        // Espera o contexto para não piscar "Meus filhos" antes de abrir a home.
        if (educa.isLoading && !splashTimedOut) return null;
        return postAuthLocation();
      }

      if (auth.isLoading && !splashTimedOut) return null;
      if (!authenticated) {
        return _isPublicLocation(location) ? null : '/welcome';
      }
      // Logado: não força saída das telas de vínculo (pode adicionar outra escola).
      if (location == '/welcome' ||
          location == '/login' ||
          location == '/register' ||
          location == '/recover') {
        if (educa.isLoading && !splashTimedOut) return null;
        return postAuthLocation();
      }
      return null;
    },
    routes: [
      GoRoute(path: '/splash', builder: (_, _) => const SplashPage()),
      GoRoute(path: '/welcome', builder: (_, _) => const WelcomePage()),
      GoRoute(path: '/login', builder: (_, _) => const GlobalLoginPage()),
      GoRoute(path: '/register', builder: (_, _) => const RegisterPage()),
      GoRoute(path: '/recover', builder: (_, _) => const RecoverPage()),
      // O `/students` do white label é o seletor de aluno; aqui é Meus filhos
      // (a home e o perfil já navegam para essa rota).
      GoRoute(path: '/students', builder: (_, _) => const MeusFilhosPage()),
      GoRoute(
        path: '/escolas/descobrir',
        builder: (_, _) => const SchoolDiscoveryPage(),
      ),
      GoRoute(
        path: '/escolas/vincular',
        builder: (_, state) => SchoolLinkPage(
          code: state.uri.queryParameters['code'],
          inviteToken: state.uri.queryParameters['invite'],
        ),
      ),
      // Caminho https://app.educatudo.com/vincular/escola/CODE entregue pelo SO.
      GoRoute(
        path: '/vincular/escola/:code',
        redirect: (_, state) =>
            SchoolLinkIntent(code: state.pathParameters['code']).location,
      ),
      GoRoute(
        path: '/vincular/convite/:token',
        redirect: (_, state) => SchoolLinkIntent(
          inviteToken: state.pathParameters['token'],
        ).location,
      ),
      academicShellRoute(),
    ],
  );

  void handleLink(Uri uri) {
    final intent = SchoolLinkIntent.parse(uri.toString());
    if (intent == null) return;
    // QR/código é público: CPF+senha da escola abre a sessão e vincula.
    router.go(intent.location);
  }

  final links = ref.read(deepLinkSourceProvider);
  unawaited(
    links.initialLink().then((uri) {
      if (uri != null) handleLink(uri);
    }),
  );
  final subscription = links.links.listen(handleLink);

  ref.onDispose(() {
    subscription.cancel();
    router.dispose();
    refresh.dispose();
  });
  return router;
}

class _RouterRefresh extends ChangeNotifier {
  void ping() => notifyListeners();
}
