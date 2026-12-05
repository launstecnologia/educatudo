import '../../../core/theme/school_palette.dart';

enum SchoolLinkMethod { credentials, invite }

/// Marca pública da escola (resolvida por código ou convite).
class SchoolBrand {
  const SchoolBrand({
    required this.code,
    required this.name,
    this.logoUrl,
    this.palette,
    this.linkMethods = const {SchoolLinkMethod.credentials},
  });

  final String code;
  final String name;
  final String? logoUrl;
  final SchoolPalette? palette;
  final Set<SchoolLinkMethod> linkMethods;

  factory SchoolBrand.fromJson(Map<String, dynamic> json) {
    final methods = <SchoolLinkMethod>{};
    final raw = json['link_methods'];
    if (raw is List) {
      for (final item in raw) {
        switch ('$item') {
          case 'credentials' || 'credenciais':
            methods.add(SchoolLinkMethod.credentials);
          case 'invite' || 'convite':
            methods.add(SchoolLinkMethod.invite);
        }
      }
    }
    final logo = json['logo_url'];
    return SchoolBrand(
      code: '${json['code'] ?? json['codigo'] ?? ''}',
      name: (json['name'] ?? json['nome'] ?? 'Escola') as String,
      logoUrl: logo is String && logo.trim().isNotEmpty ? logo.trim() : null,
      palette: SchoolPalette.fromJson(json['theme']),
      linkMethods: methods.isEmpty
          ? const {SchoolLinkMethod.credentials}
          : methods,
    );
  }
}
