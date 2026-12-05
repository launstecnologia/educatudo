import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../app/theme/app_theme.dart';
import '../../../core/config/product_config.dart';
import '../../global_auth/presentation/widgets/educa_auth_scaffold.dart';

/// Mantém a splash visível por um tempo mínimo para a marca aparecer
/// mesmo quando a sessão resolve rápido.
final splashMinDelayProvider = FutureProvider<void>((ref) async {
  await Future<void>.delayed(const Duration(milliseconds: 1200));
});

/// Teto absoluto: se a sessão/API travar, a splash ainda libera o fluxo.
final splashTimeoutProvider = FutureProvider<void>((ref) async {
  await Future<void>.delayed(const Duration(seconds: 4));
});

class SplashPage extends ConsumerStatefulWidget {
  const SplashPage({super.key});

  @override
  ConsumerState<SplashPage> createState() => _SplashPageState();
}

class _SplashPageState extends ConsumerState<SplashPage>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller;
  late final Animation<double> _fade;
  late final Animation<double> _scale;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 900),
    );
    _fade = CurvedAnimation(parent: _controller, curve: Curves.easeOutCubic);
    _scale = Tween<double>(begin: 0.92, end: 1).animate(
      CurvedAnimation(parent: _controller, curve: Curves.easeOutBack),
    );
    _controller.forward();
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    // Dispara delay mínimo e teto de segurança enquanto a página está montada.
    ref.watch(splashMinDelayProvider);
    ref.watch(splashTimeoutProvider);
    final isEduca = ref.watch(productConfigProvider).isEduca;
    final educa = ref.watch(productConfigProvider).theme;

    return Scaffold(
      body: DecoratedBox(
        decoration: BoxDecoration(
          gradient: LinearGradient(
            begin: Alignment.topCenter,
            end: Alignment.bottomCenter,
            colors: isEduca
                ? [educa.navy, educa.primary, educa.navy]
                : const [
                    AppTheme.navy,
                    AppTheme.primary,
                    Color(0xFF1A3F7A),
                  ],
            stops: [0.0, 0.55, 1.0],
          ),
        ),
        child: SafeArea(
          child: Stack(
            fit: StackFit.expand,
            children: [
              Center(
                child: FadeTransition(
                  opacity: _fade,
                  child: ScaleTransition(
                    scale: _scale,
                    child: Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 40),
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          if (isEduca)
                            const EducaBrandMark(size: 96)
                          else
                            Image.asset(
                              'assets/images/colegio_educa_logo_branca.png',
                              height: 120,
                              fit: BoxFit.contain,
                            ),
                          const SizedBox(height: 28),
                          Text(
                            isEduca ? 'App Educa' : 'App da família',
                            style: TextStyle(
                              color: Colors.white.withValues(alpha: 0.88),
                              fontSize: 16,
                              fontWeight: FontWeight.w500,
                              letterSpacing: 0.3,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
              Positioned(
                left: 0,
                right: 0,
                bottom: 36,
                child: FadeTransition(
                  opacity: _fade,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      SizedBox(
                        width: 22,
                        height: 22,
                        child: CircularProgressIndicator(
                          strokeWidth: 2.2,
                          color: Colors.white.withValues(alpha: 0.85),
                        ),
                      ),
                      const SizedBox(height: 14),
                      Text(
                        'Carregando…',
                        style: TextStyle(
                          color: Colors.white.withValues(alpha: 0.65),
                          fontSize: 13,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
