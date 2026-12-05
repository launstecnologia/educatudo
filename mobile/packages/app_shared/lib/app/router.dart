import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/config/product_config.dart';
import '../features/vinculos/presentation/school_theme_scope.dart';
import 'app_bottom_nav.dart';
import 'router_educa.dart';
import '../features/auth/presentation/login_page.dart';
import '../features/auth/presentation/session_controller.dart';
import '../features/auth/presentation/splash_page.dart';
import '../features/attendance/presentation/attendance_page.dart';
import '../features/class_files/presentation/class_files_page.dart';
import '../features/communication/presentation/notices_page.dart';
import '../features/communication/presentation/notifications_page.dart';
import '../features/exams/presentation/exams_page.dart';
import '../features/exercises/presentation/exercises_page.dart';
import '../features/exams/presentation/exam_subject_detail_page.dart';
import '../features/finance/presentation/finance_page.dart';
import '../features/grades/presentation/grades_page.dart';
import '../features/grades/presentation/subject_performance_page.dart';
import '../features/finance/presentation/finance_payment_page.dart';
import '../features/home/presentation/home_page.dart';
import '../features/journeys/presentation/journeys_page.dart';
import '../features/lesson_plans/presentation/lesson_plan_detail_page.dart';
import '../features/lesson_plans/presentation/lesson_plans_page.dart';
import '../features/occurrences/presentation/occurrence_detail_page.dart';
import '../features/occurrences/presentation/occurrences_page.dart';
import '../features/school_calendar/presentation/school_calendar_page.dart';
import '../features/documents/presentation/documents_page.dart';
import '../features/educaclub/presentation/educaclub_page.dart';
import '../features/student_card/presentation/student_card_page.dart';
import '../features/school_communication/presentation/school_communication_detail_page.dart';
import '../features/school_communication/presentation/school_communications_page.dart';
import '../features/report_card/presentation/report_card_page.dart';
import '../features/students/presentation/student_selector_page.dart';
import '../features/writing_journeys/presentation/writing_page.dart';

final routerProvider = Provider<GoRouter>((ref) {
  // App Educa: fluxo próprio (conta global, escolas, vínculos). O white label
  // segue abaixo, sem alteração de comportamento.
  if (ref.read(productConfigProvider).isEduca) return buildEducaRouter(ref);
  final session = ref.watch(sessionControllerProvider);
  final splashDelay = ref.watch(splashMinDelayProvider);
  return GoRouter(
    initialLocation: '/splash',
    redirect: (context, state) {
      final location = state.matchedLocation;

      // Abertura: fica na splash até a sessão resolver e o tempo mínimo passar.
      // Não forçamos /splash de novo no login (AsyncLoading), senão a marca
      // reaparece no meio do fluxo.
      if (location == '/splash') {
        if (session.isLoading || splashDelay.isLoading) return null;
        return session.value != null ? '/students' : '/login';
      }

      if (session.isLoading) return null;

      final authenticated = session.value != null;
      if (!authenticated) return location == '/login' ? null : '/login';
      if (location == '/login') return '/students';
      return null;
    },
    routes: [
      GoRoute(path: '/splash', builder: (_, _) => const SplashPage()),
      GoRoute(path: '/login', builder: (_, _) => const LoginPage()),
      GoRoute(
        path: '/students',
        builder: (_, _) => const StudentSelectorPage(),
      ),
      academicShellRoute(),
    ],
  );
});

/// Rotas acadêmicas com a barra inferior. Iguais no white label e no App Educa.
ShellRoute academicShellRoute() => ShellRoute(
  builder: (_, state, child) => SchoolThemeScope(
    child: AppShell(location: state.uri.path, child: child),
  ),
  routes: [
    GoRoute(path: '/home', builder: (_, _) => const HomePage()),
    GoRoute(path: '/educaclub', builder: (_, _) => const EducaClubPage()),
    GoRoute(
      path: '/students/:studentId/notices',
      builder: (_, state) => NoticesPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/class-files',
      builder: (_, state) => ClassFilesPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/notifications',
      builder: (_, _) => const NotificationsPage(),
    ),
    GoRoute(
      path: '/students/:studentId/school-communications',
      builder: (_, state) => SchoolCommunicationsPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/school-communications/:communicationId',
      builder: (_, state) => SchoolCommunicationDetailPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
        communicationId:
            int.tryParse(state.pathParameters['communicationId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/calendar',
      builder: (_, state) => SchoolCalendarPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/exams',
      builder: (_, state) => ExamsPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/exams/group',
      builder: (_, state) => ExamGroupDetailPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
        groupKey: state.uri.queryParameters['key'] ?? '',
      ),
    ),
    GoRoute(
      path: '/students/:studentId/grades',
      builder: (_, state) => GradesPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/performance',
      builder: (_, state) => SubjectPerformancePage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
        subject: state.uri.queryParameters['subject'] ?? '',
      ),
    ),
    GoRoute(
      path: '/students/:studentId/exercises',
      builder: (_, state) => ExercisesPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/occurrences',
      builder: (_, state) => OccurrencesPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/occurrences/:occurrenceId',
      builder: (_, state) => OccurrenceDetailPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
        occurrenceId:
            int.tryParse(state.pathParameters['occurrenceId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/documents',
      builder: (_, state) => DocumentsPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/student-card',
      builder: (_, state) => StudentCardPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/attendance',
      builder: (_, state) => AttendancePage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/report-card',
      builder: (_, state) => ReportCardPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/finance',
      builder: (_, state) => FinancePage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/finance/invoices/:source/:invoiceId/payment',
      builder: (_, state) => FinancePaymentPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
        source: state.pathParameters['source'] ?? '',
        invoiceId: int.tryParse(state.pathParameters['invoiceId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/journeys',
      builder: (_, state) => JourneysPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/lesson-plans',
      builder: (_, state) => LessonPlansPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/lesson-plans/:planId',
      builder: (_, state) => LessonPlanDetailPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
        planId: int.tryParse(state.pathParameters['planId'] ?? '') ?? 0,
      ),
    ),
    GoRoute(
      path: '/students/:studentId/writing',
      builder: (_, state) => WritingPage(
        studentId: int.tryParse(state.pathParameters['studentId'] ?? '') ?? 0,
      ),
    ),
  ],
);
