class ExerciseAttempt {
  const ExerciseAttempt({
    required this.id,
    required this.journeyId,
    required this.journeyTitle,
    this.score,
    this.completedAt,
  });

  final int id;
  final int journeyId;
  final String journeyTitle;
  final double? score;
  final DateTime? completedAt;

  factory ExerciseAttempt.fromJson(Map<String, dynamic> json) =>
      ExerciseAttempt(
        id: int.tryParse('${json['id']}') ?? 0,
        journeyId: int.tryParse('${json['journey_id']}') ?? 0,
        journeyTitle: json['journey_title']?.toString() ?? 'Jornada',
        score: double.tryParse('${json['score'] ?? ''}'),
        completedAt: DateTime.tryParse(json['completed_at']?.toString() ?? ''),
      );
}

class ExerciseSummary {
  const ExerciseSummary({
    required this.totalCompleted,
    required this.correctCount,
    required this.accuracyPercent,
    required this.latest,
  });

  final int totalCompleted;
  final int correctCount;
  final double accuracyPercent;
  final List<ExerciseAttempt> latest;

  factory ExerciseSummary.fromJson(Map<String, dynamic> json) =>
      ExerciseSummary(
        totalCompleted: int.tryParse('${json['total_completed'] ?? 0}') ?? 0,
        correctCount: int.tryParse('${json['correct_count'] ?? 0}') ?? 0,
        accuracyPercent:
            double.tryParse('${json['accuracy_percent'] ?? 0}') ?? 0,
        latest: json['latest'] is List
            ? (json['latest'] as List)
                  .whereType<Map>()
                  .map(
                    (item) => ExerciseAttempt.fromJson(
                      item.map((key, value) => MapEntry('$key', value)),
                    ),
                  )
                  .toList()
            : const [],
      );
}
