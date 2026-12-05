import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:go_router/go_router.dart';

import '../../../core/theme/educa_assets.dart';
import '../../school_discovery/domain/school_link_intent.dart';
import '../../school_discovery/presentation/school_qr_scanner.dart';

/// Tela inicial do App Educa (pré-escola): marca EducaTudo + CTA para QR.
class WelcomePage extends ConsumerWidget {
  const WelcomePage({super.key});

  static const _titlePurple = Color(0xFF5A2D91);
  static const _bodySlate = Color(0xFF41405F);
  static const _orange = Color(0xFFFF7900);

  Future<void> _openSchoolEntry(BuildContext context, WidgetRef ref) async {
    final builder = ref.read(schoolQrScannerBuilderProvider);
    if (builder == null) {
      if (!context.mounted) return;
      context.push('/escolas/descobrir');
      return;
    }

    final raw = await Navigator.of(context).push<String>(
      MaterialPageRoute(builder: (_) => SchoolQrScanPage(builder: builder)),
    );
    if (!context.mounted) return;
    if (raw == null) return; // cancelou

    final intent = SchoolLinkIntent.parse(raw);
    if (intent == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text(
            'Este QR Code não é de uma escola do App Educa. '
            'Peça o código oficial à escola ou digite-o manualmente.',
          ),
        ),
      );
      context.push('/escolas/descobrir');
      return;
    }
    context.push(intent.location);
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final media = MediaQuery.of(context);
    final width = media.size.width;
    final bottomInset = media.padding.bottom;
    final textScale = media.textScaler.scale(1);
    final titleSize = (32.0 / textScale).clamp(26.0, 36.0);
    final bodySize = (17.0 / textScale).clamp(15.0, 18.0);
    // Ondas até a borda física (home indicator por cima da cor).
    final footerHeight = 108.0 + bottomInset;

    return Scaffold(
      backgroundColor: Colors.white,
      body: Column(
        children: [
          Expanded(
            child: SafeArea(
              bottom: false,
              child: LayoutBuilder(
                builder: (context, constraints) => SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(24, 12, 24, 8),
                  child: ConstrainedBox(
                    constraints: BoxConstraints(
                      minHeight: constraints.maxHeight - 8,
                    ),
                    child: Column(
                      children: [
                        const SizedBox(height: 8),
                        Image.asset(
                          EducaAssets.logoColorida,
                          package: EducaAssets.package,
                          width: width * 0.68,
                          fit: BoxFit.contain,
                          semanticLabel: 'EducaTudo',
                        ),
                        SizedBox(height: width < 360 ? 16 : 24),
                        Image.asset(
                          EducaAssets.escolaIlustracao,
                          package: EducaAssets.package,
                          width: width * 0.9,
                          fit: BoxFit.contain,
                          semanticLabel: 'Ilustração de escola',
                        ),
                        SizedBox(height: width < 360 ? 18 : 24),
                        Text(
                          'Acompanhe a vida escolar',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            color: _titlePurple,
                            fontSize: titleSize,
                            fontWeight: FontWeight.w800,
                            height: 1.15,
                          ),
                        ),
                        const SizedBox(height: 12),
                        Text(
                          'Conecte-se à sua escola e tenha em um só lugar '
                          'notas, avisos, agenda, financeiro e muito mais.',
                          textAlign: TextAlign.center,
                          style: TextStyle(
                            color: _bodySlate,
                            fontSize: bodySize,
                            height: 1.4,
                            fontWeight: FontWeight.w400,
                          ),
                        ),
                        const SizedBox(height: 28),
                        SizedBox(
                          width: double.infinity,
                          height: 56,
                          child: FilledButton(
                            key: const Key('welcomeSchoolEntryButton'),
                            style: FilledButton.styleFrom(
                              backgroundColor: _orange,
                              foregroundColor: Colors.white,
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(18),
                              ),
                              padding: const EdgeInsets.symmetric(
                                horizontal: 18,
                              ),
                            ),
                            onPressed: () => _openSchoolEntry(context, ref),
                            child: Row(
                              children: [
                                SvgPicture.asset(
                                  EducaAssets.iconeEscola,
                                  package: EducaAssets.package,
                                  width: 26,
                                  height: 26,
                                  colorFilter: const ColorFilter.mode(
                                    Colors.white,
                                    BlendMode.srcIn,
                                  ),
                                ),
                                const SizedBox(width: 12),
                                const Expanded(
                                  child: Text(
                                    'Acompanhar minha escola',
                                    style: TextStyle(
                                      fontSize: 16.5,
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                ),
                                const Icon(Icons.chevron_right, size: 26),
                              ],
                            ),
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextButton(
                          key: const Key('welcomeManualCodeButton'),
                          onPressed: () => context.push('/escolas/descobrir'),
                          child: const Text(
                            'Tenho o código da escola',
                            style: TextStyle(
                              color: _titlePurple,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
          ExcludeSemantics(
            child: SizedBox(
              width: width,
              height: footerHeight,
              child: SvgPicture.asset(
                EducaAssets.ondas,
                package: EducaAssets.package,
                fit: BoxFit.fill,
                alignment: Alignment.bottomCenter,
                allowDrawingOutsideViewBox: true,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
