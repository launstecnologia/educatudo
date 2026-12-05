import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../../core/network/api_client.dart';
import '../domain/school_event.dart';

final schoolCalendarRepositoryProvider = Provider(
  (ref) => SchoolCalendarRepository(ref.read(dioProvider)),
);
final schoolEventsProvider = FutureProvider.family<List<SchoolEvent>, int>(
  (ref, id) => ref.read(schoolCalendarRepositoryProvider).list(id),
);

final selectedCalendarYearProvider =
    NotifierProvider.family<CalendarYearController, int, int>(
      CalendarYearController.new,
    );

class CalendarYearController extends Notifier<int> {
  CalendarYearController(this.studentId);

  final int studentId;

  @override
  int build() => DateTime.now().year;

  void select(int year) => state = year;
}

final yearCalendarProvider =
    FutureProvider.family<YearCalendar, ({int studentId, int year})>(
      (ref, key) => ref
          .read(schoolCalendarRepositoryProvider)
          .year(key.studentId, key.year),
    );

class YearCalendar {
  const YearCalendar({
    required this.events,
    required this.years,
    required this.year,
  });

  final List<SchoolEvent> events;
  final List<int> years;
  final int year;
}

class SchoolCalendarRepository {
  const SchoolCalendarRepository(this._dio);
  final Dio _dio;
  Future<List<SchoolEvent>> list(int studentId) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/calendar-events',
      queryParameters: {'ano': DateTime.now().year},
    );
    final raw = response.data is Map ? response.data['data'] : response.data;
    return raw is List
        ? raw
              .whereType<Map>()
              .map(
                (e) => SchoolEvent.fromJson(e.map((k, v) => MapEntry('$k', v))),
              )
              .toList()
        : [];
  }

  Future<YearCalendar> year(int studentId, int year) async {
    final response = await _dio.get<dynamic>(
      '/students/$studentId/calendar-events',
      queryParameters: {'ano': year},
    );
    final body = response.data is Map ? response.data as Map : const {};
    final raw = body['data'];
    final meta = body['meta'] is Map ? body['meta'] as Map : const {};
    final yearsRaw = meta['years'];
    return YearCalendar(
      year: (meta['year'] as num?)?.toInt() ?? year,
      years: yearsRaw is List
          ? [
              for (final item in yearsRaw)
                if ((int.tryParse('$item') ?? 0) > 0) int.parse('$item'),
            ]
          : const <int>[],
      events: raw is List
          ? raw
                .whereType<Map>()
                .map(
                  (event) => SchoolEvent.fromJson(
                    event.map((key, value) => MapEntry('$key', value)),
                  ),
                )
                .toList()
          : const [],
    );
  }

  Future<void> read(int studentId, int eventId) =>
      _dio.post<dynamic>('/students/$studentId/calendar-events/$eventId/read');
}
