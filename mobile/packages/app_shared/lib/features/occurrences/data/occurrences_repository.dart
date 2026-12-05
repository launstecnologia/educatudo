import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/occurrence.dart';

final occurrencesRepositoryProvider = Provider(
  (ref) => OccurrencesRepository(ref.read(dioProvider)),
);

final occurrencesProvider = FutureProvider.family<List<Occurrence>, int>(
  (ref, studentId) => ref.read(occurrencesRepositoryProvider).list(studentId),
);

class OccurrencesRepository {
  const OccurrencesRepository(this._dio);

  final Dio _dio;

  Future<List<Occurrence>> list(int studentId) async {
    try {
      final response = await _dio.get<dynamic>(
        '/students/$studentId/occurrences',
      );
      final raw = response.data is Map ? response.data['data'] : response.data;
      if (raw is! List) return const [];
      return [
        for (final item in raw)
          if (item is Map)
            Occurrence.fromJson(item.map((key, value) => MapEntry('$key', value))),
      ];
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}
