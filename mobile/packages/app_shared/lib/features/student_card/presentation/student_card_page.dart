import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:qr_flutter/qr_flutter.dart';

import '../../../core/config/app_config.dart';
import '../../../core/widgets/family_header.dart';
import '../data/student_card_repository.dart';
import '../domain/student_card.dart';

class StudentCardPage extends ConsumerWidget {
  const StudentCardPage({required this.studentId, super.key});

  final int studentId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final state = ref.watch(studentCardProvider(studentId));
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Carteirinha',
        subtitle: 'Documento do aluno para apresentar.',
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.refresh(studentCardProvider(studentId).future),
        child: state.when(
          loading: () => const Center(child: CircularProgressIndicator()),
          error: (_, _) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(24),
            children: [
              const Icon(Icons.cloud_off_outlined, size: 52),
              const SizedBox(height: 12),
              const Text(
                'Não foi possível carregar a carteirinha.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 16),
              FilledButton.tonal(
                onPressed: () => ref.invalidate(studentCardProvider(studentId)),
                child: const Text('Tentar novamente'),
              ),
            ],
          ),
          data: (card) => ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
            children: [
              if (card == null)
                const _Empty()
              else
                _CardFace(card: card),
            ],
          ),
        ),
      ),
    );
  }
}

class _Empty extends StatelessWidget {
  const _Empty();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(24),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE2E8F0)),
      ),
      child: const Text(
        'A escola ainda não emitiu a carteirinha deste aluno.',
        textAlign: TextAlign.center,
      ),
    );
  }
}

class _CardFace extends StatelessWidget {
  const _CardFace({required this.card});

  final StudentCard card;

  @override
  Widget build(BuildContext context) {
    final bar = _color(card.barColor);
    final status = _status(card.status);
    return Container(
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(18),
        border: Border.all(color: const Color(0xFFE2E8F0)),
        boxShadow: const [
          BoxShadow(
            color: Color(0x140F172A),
            blurRadius: 18,
            offset: Offset(0, 8),
          ),
        ],
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            color: bar,
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'CARTEIRINHA ESCOLAR',
                  style: TextStyle(
                    color: Colors.white,
                    fontSize: 11,
                    letterSpacing: 0.8,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 4),
                Text(
                  card.schoolName.isEmpty ? 'Escola' : card.schoolName,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 18,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(16),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                _Photo(url: card.photoUrl, name: card.name),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        card.name.isEmpty ? 'Aluno' : card.name,
                        style: const TextStyle(
                          color: Color(0xFF111827),
                          fontSize: 18,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        'RA ${card.registration.isEmpty ? '—' : card.registration}',
                        style: const TextStyle(color: Color(0xFF4B5563)),
                      ),
                      const SizedBox(height: 4),
                      Text(
                        card.className.isEmpty ? 'Sem turma' : card.className,
                        style: const TextStyle(color: Color(0xFF4B5563)),
                      ),
                      if (card.validUntil.isNotEmpty) ...[
                        const SizedBox(height: 8),
                        Text(
                          'Válida até ${card.validUntil}',
                          style: const TextStyle(
                            color: Color(0xFF111827),
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ],
                      if (status != null) ...[
                        const SizedBox(height: 6),
                        Text(
                          status.label,
                          style: TextStyle(
                            color: status.color,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ],
            ),
          ),
          if (card.validationUrl.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
              child: Column(
                children: [
                  QrImageView(
                    data: card.validationUrl,
                    size: 168,
                    backgroundColor: Colors.white,
                  ),
                  if (card.code.isNotEmpty) ...[
                    const SizedBox(height: 6),
                    Text(
                      card.code,
                      style: const TextStyle(
                        color: Color(0xFF6B7280),
                        letterSpacing: 0.6,
                      ),
                    ),
                  ],
                ],
              ),
            ),
        ],
      ),
    );
  }
}

class _Photo extends StatelessWidget {
  const _Photo({required this.url, required this.name});

  final String url;
  final String name;

  @override
  Widget build(BuildContext context) {
    final absolute = _absolute(url);
    final letter = name.trim().isEmpty ? '?' : name.characters.first;
    final fallback = Container(
      color: const Color(0xFFF3F4F6),
      alignment: Alignment.center,
      child: Text(
        letter,
        style: const TextStyle(
          color: Color(0xFF6B7280),
          fontSize: 28,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
    return ClipRRect(
      borderRadius: BorderRadius.circular(10),
      child: SizedBox(
        width: 96,
        height: 128,
        child: absolute == null
            ? fallback
            : Image.network(
                absolute,
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => fallback,
              ),
      ),
    );
  }
}

class _Status {
  const _Status(this.label, this.color);
  final String label;
  final Color color;
}

_Status? _status(String status) => switch (status) {
  'valida' => const _Status('Válida', Color(0xFF0F766E)),
  'vencida' => const _Status('Vencida', Color(0xFFB45309)),
  'cancelada' => const _Status('Cancelada', Color(0xFFB45309)),
  'inativa' => const _Status('Aluno inativo', Color(0xFFB45309)),
  _ => null,
};

Color _color(String hex) {
  final value = hex.replaceFirst('#', '');
  if (value.length != 6) return const Color(0xFF1649D8);
  final parsed = int.tryParse(value, radix: 16);
  if (parsed == null) return const Color(0xFF1649D8);
  return Color(0xFF000000 | parsed);
}

String? _absolute(String raw) {
  final value = raw.trim();
  if (value.isEmpty) return null;
  if (value.startsWith('http://') || value.startsWith('https://')) return value;
  final origin = AppConfig.apiOrigin.endsWith('/')
      ? AppConfig.apiOrigin.substring(0, AppConfig.apiOrigin.length - 1)
      : AppConfig.apiOrigin;
  if (value.startsWith('/')) return '$origin$value';
  return '$origin/$value';
}
