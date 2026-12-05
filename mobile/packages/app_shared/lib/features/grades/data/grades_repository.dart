import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_client.dart';
import '../domain/grade_board.dart';
import '../domain/subject_performance.dart';

final gradesRepositoryProvider = Provider(
  (ref) => GradesRepository(ref.read(dioProvider)),
);

final gradeBoardProvider = FutureProvider.family<GradeBoard, int>(
  (ref, studentId) => ref.read(gradesRepositoryProvider).load(studentId),
);

final subjectPerformanceProvider =
    FutureProvider.family<List<SubjectPerformance>, int>(
      (ref, studentId) =>
          ref.read(gradesRepositoryProvider).performance(studentId),
    );

class GradesRepository {
  const GradesRepository(this._dio);
  final Dio _dio;

  Future<GradeBoard> load(int studentId) async {
    try {
      final response = await _dio.get<dynamic>(
        '/students/$studentId/exam-events',
      );
      final raw = response.data is Map ? response.data['data'] : null;
      return GradeBoard.fromJson(
        raw is Map
            ? raw.map((key, value) => MapEntry('$key', value))
            : const <String, dynamic>{},
      );
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }

  Future<List<SubjectPerformance>> performance(int studentId) async {
    try {
      final response = await _dio.get<dynamic>(
        '/students/$studentId/subject-performance',
      );
      final raw = response.data is Map ? response.data['data'] : null;
      if (raw is! List) return const [];
      return raw
          .whereType<Map>()
          .map(
            (item) => SubjectPerformance.fromJson(
              item.map((key, value) => MapEntry('$key', value)),
            ),
          )
          .toList();
    } on DioException catch (error) {
      throw mapDioException(error);
    }
  }
}
