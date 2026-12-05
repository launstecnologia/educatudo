import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/exercise_summary.dart';

final exercisesRepositoryProvider = Provider(
  (ref) => ExercisesRepository(ref.read(dioProvider)),
);

final exerciseSummaryProvider = FutureProvider.family<ExerciseSummary, int>(
  (ref, studentId) => ref.read(exercisesRepositoryProvider).load(studentId),
);

class ExercisesRepository {
  const ExercisesRepository(this._dio);
  final Dio _dio;

  Future<ExerciseSummary> load(int studentId) async {
    try {
      final response = await _dio.get<dynamic>(
        '/students/$studentId/exercises',
      );
      final raw = response.data is Map ? response.data['data'] : null;
      return ExerciseSummary.fromJson(
        raw is Map
            ? raw.map((key, value) => MapEntry('$key', value))
            : const <String, dynamic>{},
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}
