class FamilyDocuments {
  const FamilyDocuments({
    required this.files,
    required this.health,
    required this.declarations,
    required this.available,
  });

  final List<FamilyFile> files;
  final HealthRecord? health;
  final List<FamilyDeclaration> declarations;
  final bool available;

  factory FamilyDocuments.fromJson(Map<String, dynamic> json, {required bool available}) {
    final files = json['files'];
    final declarations = json['declarations'];
    final health = json['health'];
    return FamilyDocuments(
      files: files is List
          ? files.whereType<Map>().map((item) => FamilyFile.fromJson(_map(item))).toList()
          : const [],
      health: health is Map ? HealthRecord.fromJson(_map(health)) : null,
      declarations: declarations is List
          ? declarations
                .whereType<Map>()
                .map((item) => FamilyDeclaration.fromJson(_map(item)))
                .toList()
          : const [],
      available: available,
    );
  }
}

class FamilyFile {
  const FamilyFile({
    required this.id,
    required this.type,
    required this.title,
    required this.name,
    required this.status,
    required this.canAttach,
  });

  final int id;
  final String type;
  final String title;
  final String name;
  final String status;
  final bool canAttach;

  factory FamilyFile.fromJson(Map<String, dynamic> json) => FamilyFile(
    id: int.tryParse('${json['id']}') ?? 0,
    type: '${json['type'] ?? json['tipo'] ?? ''}',
    title: '${json['title'] ?? ''}',
    name: '${json['file_name'] ?? json['name'] ?? ''}',
    status: '${json['status'] ?? 'pendente'}',
    canAttach: json['can_attach'] == true || '${json['status'] ?? 'pendente'}' == 'pendente',
  );
}

class HealthRecord {
  const HealthRecord({
    required this.values,
    required this.usesTransport,
    required this.hash,
    required this.updatedAt,
  });

  final Map<String, String> values;
  final bool usesTransport;
  final String hash;
  final String? updatedAt;

  static const fields = [
    'tipo_sanguineo',
    'plano_saude',
    'plano_saude_numero',
    'hospital_referencia',
    'alergias',
    'medicamentos_uso',
    'condicoes_cronicas',
    'deficiencias_obs',
    'contato_emergencia_nome',
    'contato_emergencia_telefone',
    'contato_emergencia_parentesco',
    'restricoes_alimentares',
    'alimentacao_obs',
    'transporte_tipo',
    'transporte_rota',
    'transporte_ponto',
    'transporte_responsavel',
    'transporte_telefone',
    'observacoes_gerais',
  ];

  factory HealthRecord.fromJson(Map<String, dynamic> json) => HealthRecord(
    values: {for (final field in fields) field: '${json[field] ?? ''}'},
    usesTransport:
        json['usa_transporte_escolar'] == true ||
        json['usa_transporte_escolar'] == 1 ||
        json['usa_transporte_escolar'] == '1',
    hash: '${json['hash'] ?? ''}',
    updatedAt: json['updated_at']?.toString(),
  );

  String text(String field) => values[field] ?? '';

  static const empty = HealthRecord(
    values: {
      'tipo_sanguineo': '',
      'plano_saude': '',
      'plano_saude_numero': '',
      'hospital_referencia': '',
      'alergias': '',
      'medicamentos_uso': '',
      'condicoes_cronicas': '',
      'deficiencias_obs': '',
      'contato_emergencia_nome': '',
      'contato_emergencia_telefone': '',
      'contato_emergencia_parentesco': '',
      'restricoes_alimentares': '',
      'alimentacao_obs': '',
      'transporte_tipo': '',
      'transporte_rota': '',
      'transporte_ponto': '',
      'transporte_responsavel': '',
      'transporte_telefone': '',
      'observacoes_gerais': '',
    },
    usesTransport: false,
    hash: '',
    updatedAt: null,
  );

  bool sameContent(HealthRecord other) {
    if (usesTransport != other.usesTransport) return false;
    for (final field in fields) {
      if (text(field).trim() != other.text(field).trim()) return false;
    }
    return true;
  }

  Map<String, String> toJson() => {
    ...values,
    'usa_transporte_escolar': usesTransport ? '1' : '0',
  };
}

class FamilyDeclaration {
  const FamilyDeclaration({
    required this.id,
    required this.title,
    required this.text,
    required this.version,
    required this.accepted,
    required this.hash,
    required this.acceptedAt,
  });

  final int id;
  final String title;
  final String text;
  final int version;
  final bool accepted;
  final String? hash;
  final String? acceptedAt;

  factory FamilyDeclaration.fromJson(Map<String, dynamic> json) => FamilyDeclaration(
    id: int.tryParse('${json['id']}') ?? 0,
    title: '${json['title'] ?? ''}',
    text: '${json['text'] ?? ''}',
    version: int.tryParse('${json['version']}') ?? 1,
    accepted: json['accepted'] == true,
    hash: json['hash']?.toString(),
    acceptedAt: json['accepted_at']?.toString(),
  );
}

Map<String, dynamic> _map(Map raw) =>
    raw.map((key, value) => MapEntry('$key', value));
