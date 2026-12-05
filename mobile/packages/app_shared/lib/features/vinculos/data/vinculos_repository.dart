import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../../../core/network/app_api_client.dart';
import '../../../core/theme/school_palette.dart';
import '../domain/vinculo.dart';

final vinculosRepositoryProvider = Provider<VinculosRepository>(
  (ref) => VinculosRepository(
    global: ref.read(globalDioProvider),
    school: ref.read(schoolDioProvider),
  ),
);

/// Contexto da escola ativa (`GET /escola/context`).
class SchoolContextInfo {
  const SchoolContextInfo({this.palette, this.features = const {}});

  final SchoolPalette? palette;
  final Set<String> features;
}

class VinculosRepository {
  const VinculosRepository({required this._global, required this._school});

  final Dio _global;
  final Dio _school;

  /// `GET /api/app/v1/vinculos` — vínculos da conta com alunos de cada escola.
  Future<List<Vinculo>> list() async {
    try {
      final response = await _global.get<Map<String, dynamic>>('/vinculos');
      final data = response.data!['data'] as List<dynamic>;
      return data
          .whereType<Map<String, dynamic>>()
          .map(Vinculo.fromJson)
          .toList(growable: false);
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  /// `GET /api/app/v1/escola/context` com `X-Vinculo` — tema e módulos liberados.
  Future<SchoolContextInfo> schoolContext() async {
    try {
      final response = await _school.get<Map<String, dynamic>>('/context');
      final data = response.data!['data'] as Map<String, dynamic>;
      final features = data['features'];
      return SchoolContextInfo(
        palette: SchoolPalette.fromJson(data['theme']),
        features: features is List
            ? features.map((item) => '$item').toSet()
            : const {},
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}
