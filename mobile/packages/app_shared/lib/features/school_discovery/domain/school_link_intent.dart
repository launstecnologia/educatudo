import '../../../core/config/app_config.dart';

/// O que o responsável trouxe para vincular: código da escola e/ou convite.
///
/// Origens aceitas ([parse]):
/// - código digitado (`ABC123`);
/// - `educa://vincular/escola/ABC123`;
/// - `https://app.educatudo.com/vincular/escola/ABC123`;
/// - `.../vincular/convite/<token>` ou `?invite=<token>`;
/// - conteúdo de QR Code com qualquer um dos formatos acima.
class SchoolLinkIntent {
  const SchoolLinkIntent({this.code, this.inviteToken})
    : assert(code != null || inviteToken != null);

  final String? code;
  final String? inviteToken;

  /// Rota interna do App Educa.
  String get location => Uri(
    path: '/escolas/vincular',
    queryParameters: {'code': ?code, 'invite': ?inviteToken},
  ).toString();

  @override
  bool operator ==(Object other) =>
      other is SchoolLinkIntent &&
      other.code == code &&
      other.inviteToken == inviteToken;

  @override
  int get hashCode => Object.hash(code, inviteToken);

  static final _plainCode = RegExp(r'^[A-Za-z0-9][A-Za-z0-9_-]{1,63}$');
  /// Token em claro do convite (48 hex), como emitido pelo admin.
  static final _inviteToken = RegExp(r'^[a-f0-9]{48}$');

  /// Extrai só o token do convite de um código puro, link web ou deep link.
  static String? extractInviteToken(String? raw) {
    final text = raw?.trim() ?? '';
    if (text.isEmpty) return null;
    if (_inviteToken.hasMatch(text)) return text;
    return parse(text)?.inviteToken;
  }

  static SchoolLinkIntent? parse(String? raw) {
    final text = raw?.trim() ?? '';
    if (text.isEmpty) return null;

    if (!text.contains('://') && !text.contains('/') && !text.contains('?')) {
      // Token de convite (48 hex) não é código de escola.
      if (_inviteToken.hasMatch(text)) {
        return SchoolLinkIntent(inviteToken: text);
      }
      return _plainCode.hasMatch(text) ? SchoolLinkIntent(code: text) : null;
    }

    final uri = Uri.tryParse(text);
    if (uri == null) return null;
    final isWeb = uri.scheme == 'http' || uri.scheme == 'https';
    if (isWeb && uri.host != AppConfig.deepLinkHost) return null;
    if (!isWeb && uri.scheme != AppConfig.deepLinkScheme && uri.hasScheme) {
      return null;
    }

    // `educa://vincular/escola/X` traz "vincular" como host.
    // `https://app.educatudo.com/convite/TOKEN` também (sem "vincular").
    final segments = [
      if (!isWeb && uri.host.isNotEmpty) uri.host,
      ...uri.pathSegments.where((segment) => segment.isNotEmpty),
    ];
    String? code = _after(segments, 'escola');
    String? invite = _after(segments, 'convite');

    code ??= _query(uri, const ['code', 'codigo']);
    invite ??= _query(uri, const ['invite', 'convite', 'token']);

    if (code == null && invite == null) return null;
    return SchoolLinkIntent(code: code, inviteToken: invite);
  }

  static String? _after(List<String> segments, String marker) {
    final index = segments.indexOf(marker);
    if (index < 0 || index + 1 >= segments.length) return null;
    final value = segments[index + 1].trim();
    return value.isEmpty ? null : value;
  }

  static String? _query(Uri uri, List<String> keys) {
    for (final key in keys) {
      final value = uri.queryParameters[key]?.trim();
      if (value != null && value.isNotEmpty) return value;
    }
    return null;
  }
}
