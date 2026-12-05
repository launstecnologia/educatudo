import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../attendance/data/attendance_repository.dart';
import '../../class_files/data/class_files_repository.dart';
import '../../communication/data/notices_repository.dart';
import '../../documents/data/documents_repository.dart';
import '../../exams/data/exams_repository.dart';
import '../../exercises/data/exercises_repository.dart';
import '../../finance/data/finance_repository.dart';
import '../../grades/data/grades_repository.dart';
import '../../home/data/home_repository.dart';
import '../../journeys/data/journeys_repository.dart';
import '../../lesson_plans/data/lesson_plans_repository.dart';
import '../../occurrences/data/occurrences_repository.dart';
import '../../report_card/data/report_card_repository.dart';
import '../../school_calendar/data/school_calendar_repository.dart';
import '../../school_communication/data/school_communication_repository.dart';
import '../../student_card/data/student_card_repository.dart';
import '../../students/data/students_repository.dart';
import '../../writing_journeys/data/writing_repository.dart';

/// Descarta o cache acadêmico ao trocar de escola ou sair.
///
/// Os providers `family` são chaveados só por `studentId` (inteiro do tenant).
/// Duas escolas podem ter o mesmo id, então sem isto a tela mostraria dados
/// da escola anterior. Ao criar um provider acadêmico novo no `app_shared`,
/// inclua-o aqui.
void resetSchoolScopedProviders(Ref ref) {
  ref
    ..invalidate(studentsProvider)
    ..invalidate(homeSummaryProvider)
    ..invalidate(schoolEventsProvider)
    ..invalidate(selectedCalendarYearProvider)
    ..invalidate(yearCalendarProvider)
    ..invalidate(noticesProvider)
    ..invalidate(classFilesProvider)
    ..invalidate(classFileDetailProvider)
    ..invalidate(schoolCommunicationsProvider)
    ..invalidate(schoolMessagesProvider)
    ..invalidate(schoolCommunicationProvider)
    ..invalidate(examsProvider)
    ..invalidate(gradeBoardProvider)
    ..invalidate(subjectPerformanceProvider)
    ..invalidate(exerciseSummaryProvider)
    ..invalidate(occurrencesProvider)
    ..invalidate(documentsProvider)
    ..invalidate(studentCardProvider)
    ..invalidate(accessHistoryProvider)
    ..invalidate(absencesProvider)
    ..invalidate(reportCardsProvider)
    ..invalidate(financeOverviewProvider)
    ..invalidate(financePaymentProvider)
    ..invalidate(journeysProvider)
    ..invalidate(lessonPlansProvider)
    ..invalidate(lessonPlanProvider)
    ..invalidate(writingJourneysProvider)
    ..invalidate(essaysProvider);
}
