import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import '../../../core/config/app_config.dart';
import '../../../core/config/product_config.dart';
import '../../../core/network/api_exception.dart';
import '../../../core/theme/educa_assets.dart';
import '../../auth/domain/parent.dart';
import '../../auth/presentation/session_controller.dart';
import '../../communication/data/notifications_repository.dart';
import '../../school_calendar/data/school_calendar_repository.dart';
import '../../school_calendar/domain/school_event.dart';
import '../../students/domain/student.dart';
import '../../students/presentation/selected_student_controller.dart';
import '../../students/presentation/student_avatar.dart';
import '../../vinculos/presentation/educa_context_controller.dart';
import '../../vinculos/presentation/widgets/educa_context_switchers.dart';
import '../data/home_repository.dart';

class HomePage extends ConsumerWidget {
  const HomePage({super.key});
  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final parent = ref.watch(sessionControllerProvider).value,
        student = ref.watch(selectedStudentProvider);
    final product = ref.watch(productConfigProvider);
    final schoolLogoUrl = product.isEduca
        ? ref.watch(educaContextProvider).value?.activeVinculo?.school.logoUrl
        : null;
    final schoolName = product.isEduca
        ? ref.watch(educaContextProvider).value?.activeVinculo?.school.name
        : null;
    final notifications = ref.watch(notificationHistoryProvider);
    final unread = notifications.maybeWhen(
      data: (items) => items.any((item) => !item.read),
      orElse: () => false,
    );
    if (student == null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (context.mounted) context.go('/students');
      });
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    final summary = ref.watch(homeSummaryProvider(student.id));
    final agenda = ref.watch(schoolEventsProvider(student.id));
    final top = MediaQuery.paddingOf(context).top;
    return Scaffold(
      backgroundColor: const Color(0xFFF3F6FC),
      body: RefreshIndicator(
        onRefresh: () async {
          await Future.wait([
            ref.refresh(homeSummaryProvider(student.id).future),
            ref.refresh(schoolEventsProvider(student.id).future),
            ref.refresh(notificationHistoryProvider.future),
          ]);
        },
        child: ListView(
          padding: const EdgeInsets.only(bottom: 28),
          children: [
            _HomeHeader(
              parentName: parent?.name ?? 'Responsável',
              parentPhotoUrl: parent?.photoUrl,
              student: student,
              topInset: top,
              unread: unread,
              schoolLogoUrl: schoolLogoUrl,
              schoolName: schoolName,
              useSchoolBranding: product.isEduca,
              onNotifications: () => context.push('/notifications'),
              onProfile: () => _profile(context, ref),
              onChange: () => context.go('/students'),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 20, 0),
              child: agenda.when(
                loading: () => const LinearProgressIndicator(),
                error: (_, _) => _Error(
                  onRetry: () =>
                      ref.invalidate(schoolEventsProvider(student.id)),
                ),
                data: (events) => _NextAgendaCard(
                  event: _nextEvent(events),
                  onTap: () => context.push('/students/${student.id}/calendar'),
                ),
              ),
            ),
            const Padding(
              padding: EdgeInsets.fromLTRB(20, 18, 20, 8),
              child: Text(
                'Acompanhamento',
                style: TextStyle(
                  color: Color(0xFF111827),
                  fontSize: 22,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: 20),
              child: _EducaClubCard(),
            ),
            const SizedBox(height: 12),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: _QuickGrid(studentId: student.id),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 8, 12, 0),
              child: Row(
                children: [
                  const Expanded(
                    child: Text(
                      'Atividade recente',
                      style: TextStyle(
                        color: Color(0xFF111827),
                        fontSize: 22,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  TextButton(
                    onPressed: () => context.push('/notifications'),
                    child: const Text('Ver todas'),
                  ),
                ],
              ),
            ),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 20),
              child: summary.when(
                loading: () => const SizedBox(),
                error: (_, _) => const SizedBox(),
                data: (data) => _RecentActivity(
                  items: data.recentActivity,
                  studentId: student.id,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  SchoolEvent? _nextEvent(List<SchoolEvent> events) {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    bool upcoming(SchoolEvent event) {
      final start = event.startsAt.toLocal();
      final startDay = DateTime(start.year, start.month, start.day);
      if (event.allDay) {
        final end = event.endsAt?.toLocal();
        final endDay = end == null
            ? startDay
            : DateTime(end.year, end.month, end.day);
        return !endDay.isBefore(today);
      }
      return !start.isBefore(now);
    }

    final next = events.where(upcoming).toList()
      ..sort((a, b) => a.startsAt.compareTo(b.startsAt));
    return next.isEmpty ? null : next.first;
  }

  Future<void> _profile(BuildContext context, WidgetRef ref) async {
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (sheetContext) => _ProfileSheet(
        onSwitchStudent: () {
          Navigator.pop(sheetContext);
          context.go('/students');
        },
        onLogout: () {
          Navigator.pop(sheetContext);
          ref.read(sessionControllerProvider.notifier).logout();
        },
      ),
    );
  }
}

class _ProfileSheet extends ConsumerStatefulWidget {
  const _ProfileSheet({
    required this.onSwitchStudent,
    required this.onLogout,
  });

  final VoidCallback onSwitchStudent;
  final VoidCallback onLogout;

  @override
  ConsumerState<_ProfileSheet> createState() => _ProfileSheetState();
}

class _ProfileSheetState extends ConsumerState<_ProfileSheet> {
  bool _uploading = false;

  @override
  Widget build(BuildContext context) {
    final parent = ref.watch(sessionControllerProvider).value;
    final isEduca = ref.watch(productConfigProvider).isEduca;
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(24, 12, 24, 24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              width: 40,
              height: 4,
              margin: const EdgeInsets.only(bottom: 16),
              decoration: BoxDecoration(
                color: const Color(0xFFE2E8F0),
                borderRadius: BorderRadius.circular(4),
              ),
            ),
            Stack(
              alignment: Alignment.bottomRight,
              children: [
                _ParentAvatar(parent: parent, radius: 40),
                Material(
                  color: const Color(0xFF1649D8),
                  shape: const CircleBorder(),
                  child: InkWell(
                    customBorder: const CircleBorder(),
                    onTap: _uploading ? null : _changePhoto,
                    child: Padding(
                      padding: const EdgeInsets.all(8),
                      child: _uploading
                          ? const SizedBox(
                              width: 16,
                              height: 16,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : const Icon(
                              Icons.camera_alt_outlined,
                              size: 16,
                              color: Colors.white,
                            ),
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 12),
            Text(
              parent?.name ?? 'Responsável',
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 16),
            if (isEduca) ...[
              const EducaContextSwitchers(),
              const SizedBox(height: 8),
            ],
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Alterar foto'),
              subtitle: const Text('Galeria ou câmera · JPG, PNG ou WebP'),
              enabled: !_uploading,
              onTap: _changePhoto,
            ),
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.switch_account),
              title: Text(isEduca ? 'Meus filhos e escolas' : 'Trocar aluno'),
              onTap: widget.onSwitchStudent,
            ),
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: const Icon(Icons.logout),
              title: const Text('Sair'),
              onTap: widget.onLogout,
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _changePhoto() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 8, 8, 12),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              ListTile(
                leading: const Icon(Icons.photo_library_outlined, color: Color(0xFF1649D8)),
                title: const Text('Galeria'),
                onTap: () => Navigator.pop(sheetContext, ImageSource.gallery),
              ),
              ListTile(
                leading: const Icon(Icons.photo_camera_outlined, color: Color(0xFF1649D8)),
                title: const Text('Câmera'),
                onTap: () => Navigator.pop(sheetContext, ImageSource.camera),
              ),
            ],
          ),
        ),
      ),
    );
    if (!mounted || source == null) return;

    final picked = await ImagePicker().pickImage(
      source: source,
      maxWidth: 1200,
      imageQuality: 85,
    );
    if (!mounted || picked == null) return;

    setState(() => _uploading = true);
    try {
      await ref.read(sessionControllerProvider.notifier).updatePhoto(picked.path);
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Foto atualizada.')),
      );
    } on ApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(error.message)),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Não foi possível atualizar a foto.')),
      );
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }
}

class _ParentAvatar extends StatelessWidget {
  const _ParentAvatar({required this.parent, this.radius = 20});

  final Parent? parent;
  final double radius;

  @override
  Widget build(BuildContext context) {
    final url = _absolute(parent?.photoUrl);
    final fallback = CircleAvatar(
      radius: radius,
      backgroundColor: const Color(0xFFDCE9FF),
      child: Icon(
        Icons.person_outline,
        size: radius,
        color: const Color(0xFF1D4ED8),
      ),
    );
    if (url == null) return fallback;
    return ClipOval(
      child: Image.network(
        url,
        width: radius * 2,
        height: radius * 2,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => fallback,
        loadingBuilder: (context, child, progress) =>
            progress == null ? child : fallback,
      ),
    );
  }

  String? _absolute(String? raw) {
    final value = raw?.trim() ?? '';
    if (value.isEmpty) return null;
    if (value.startsWith('http://') || value.startsWith('https://')) {
      return value;
    }
    final origin = AppConfig.apiOrigin.endsWith('/')
        ? AppConfig.apiOrigin.substring(0, AppConfig.apiOrigin.length - 1)
        : AppConfig.apiOrigin;
    if (value.startsWith('/')) return '$origin$value';
    return '$origin/$value';
  }
}

class _HomeHeader extends StatelessWidget {
  const _HomeHeader({
    required this.parentName,
    this.parentPhotoUrl,
    required this.student,
    required this.topInset,
    required this.unread,
    this.schoolLogoUrl,
    this.schoolName,
    this.useSchoolBranding = false,
    required this.onNotifications,
    required this.onProfile,
    required this.onChange,
  });

  final String parentName;
  final String? parentPhotoUrl;
  final Student student;
  final double topInset;
  final bool unread;
  final String? schoolLogoUrl;
  final String? schoolName;
  final bool useSchoolBranding;
  final VoidCallback onNotifications, onProfile, onChange;

  @override
  Widget build(BuildContext context) {
    final hour = DateTime.now().hour;
    final greeting = hour < 12
        ? 'Bom dia'
        : hour < 18
        ? 'Boa tarde'
        : 'Boa noite';
    final firstName = parentName.split(' ').first;
    final classLabel = [
      student.classGrade,
      student.className,
    ].whereType<String>().where((value) => value.trim().isNotEmpty).join(' • ');

    return Container(
      width: double.infinity,
      padding: EdgeInsets.fromLTRB(20, topInset + 8, 12, 22),
      decoration: const BoxDecoration(
        image: DecorationImage(
          image: AssetImage('assets/images/home_header_ondas.jpg'),
          fit: BoxFit.cover,
          alignment: Alignment.bottomCenter,
        ),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: _HeaderSchoolLogo(
                  logoUrl: schoolLogoUrl,
                  schoolName: schoolName,
                  useSchoolBranding: useSchoolBranding,
                ),
              ),
              _HeaderIcon(
                icon: Icons.notifications_none,
                tooltip: 'Avisos',
                showDot: unread,
                onTap: onNotifications,
              ),
              _HeaderProfileButton(
                photoUrl: parentPhotoUrl,
                onTap: onProfile,
              ),
            ],
          ),
          const SizedBox(height: 16),
          Text(
            '$greeting, $firstName!',
            style: const TextStyle(
              color: Colors.white,
              fontSize: 26,
              fontWeight: FontWeight.w800,
              height: 1.15,
            ),
          ),
          const SizedBox(height: 4),
          const Text(
            'Acompanhe a vida escolar de perto.',
            style: TextStyle(color: Color(0xFFDBEAFE), fontSize: 14),
          ),
          const SizedBox(height: 18),
          Padding(
            padding: const EdgeInsets.only(right: 8),
            child: Material(
              color: Colors.white,
              elevation: 6,
              shadowColor: const Color(0x33102850),
              borderRadius: BorderRadius.circular(18),
              child: InkWell(
                onTap: onChange,
                borderRadius: BorderRadius.circular(18),
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(12, 10, 4, 10),
                  child: Row(
                    children: [
                      StudentAvatar(student: student, radius: 24),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              student.name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                color: Color(0xFF111827),
                                fontSize: 16,
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                            const SizedBox(height: 2),
                            Text(
                              classLabel.isEmpty
                                  ? 'Aluno selecionado'
                                  : classLabel,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(color: Color(0xFF64748B)),
                            ),
                          ],
                        ),
                      ),
                      IconButton(
                        onPressed: onChange,
                        tooltip: 'Trocar aluno',
                        icon: const Icon(
                          Icons.swap_horiz,
                          color: Color(0xFF1649D8),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Logo no header: no App Educa usa a marca da escola (horizontal ou 1x1);
/// no white label mantém o asset do Colégio Educa.
class _HeaderSchoolLogo extends StatelessWidget {
  const _HeaderSchoolLogo({
    this.logoUrl,
    this.schoolName,
    this.useSchoolBranding = false,
  });

  final String? logoUrl;
  final String? schoolName;
  final bool useSchoolBranding;

  static const _height = 46.0;
  static const _maxWidth = 220.0;

  @override
  Widget build(BuildContext context) {
    if (!useSchoolBranding) {
      return Image.asset(
        'assets/images/colegio_educa_logo_branca.png',
        height: _height,
        alignment: Alignment.centerLeft,
        fit: BoxFit.contain,
      );
    }
    final url = logoUrl?.trim();
    if (url != null && url.isNotEmpty) {
      return Align(
        alignment: Alignment.centerLeft,
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: _maxWidth,
            maxHeight: _height,
          ),
          child: Image.network(
            url,
            height: _height,
            fit: BoxFit.contain,
            alignment: Alignment.centerLeft,
            errorBuilder: (_, _, _) => _fallbackName(),
            loadingBuilder: (context, child, progress) =>
                progress == null ? child : _fallbackName(),
          ),
        ),
      );
    }
    return _fallbackName();
  }

  Widget _fallbackName() {
    final name = (schoolName ?? '').trim();
    if (name.isNotEmpty) {
      return Text(
        name,
        maxLines: 1,
        overflow: TextOverflow.ellipsis,
        style: const TextStyle(
          color: Colors.white,
          fontSize: 18,
          fontWeight: FontWeight.w800,
        ),
      );
    }
    return Image.asset(
      EducaAssets.logoBranca,
      package: EducaAssets.package,
      height: _height,
      alignment: Alignment.centerLeft,
      fit: BoxFit.contain,
    );
  }
}

class _HeaderIcon extends StatelessWidget {
  const _HeaderIcon({
    required this.icon,
    required this.tooltip,
    required this.onTap,
    this.showDot = false,
  });

  final IconData icon;
  final String tooltip;
  final VoidCallback onTap;
  final bool showDot;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(left: 4),
      child: Stack(
        clipBehavior: Clip.none,
        children: [
          Material(
            color: Colors.white.withValues(alpha: 0.18),
            shape: const CircleBorder(),
            child: IconButton(
              onPressed: onTap,
              tooltip: tooltip,
              icon: Icon(icon, color: Colors.white),
            ),
          ),
          if (showDot)
            const Positioned(
              right: 8,
              top: 8,
              child: CircleAvatar(radius: 4, backgroundColor: Color(0xFFEF4444)),
            ),
        ],
      ),
    );
  }
}

class _HeaderProfileButton extends StatelessWidget {
  const _HeaderProfileButton({required this.onTap, this.photoUrl});

  final VoidCallback onTap;
  final String? photoUrl;

  @override
  Widget build(BuildContext context) {
    final url = _absolute(photoUrl);
    return Padding(
      padding: const EdgeInsets.only(left: 4),
      child: Material(
        color: Colors.white.withValues(alpha: 0.18),
        shape: const CircleBorder(),
        child: IconButton(
          onPressed: onTap,
          tooltip: 'Perfil',
          icon: url == null
              ? const Icon(Icons.person_outline, color: Colors.white)
              : ClipOval(
                  child: Image.network(
                    url,
                    width: 24,
                    height: 24,
                    fit: BoxFit.cover,
                    errorBuilder: (_, _, _) =>
                        const Icon(Icons.person_outline, color: Colors.white),
                  ),
                ),
        ),
      ),
    );
  }

  String? _absolute(String? raw) {
    final value = raw?.trim() ?? '';
    if (value.isEmpty) return null;
    if (value.startsWith('http://') || value.startsWith('https://')) {
      return value;
    }
    final origin = AppConfig.apiOrigin.endsWith('/')
        ? AppConfig.apiOrigin.substring(0, AppConfig.apiOrigin.length - 1)
        : AppConfig.apiOrigin;
    if (value.startsWith('/')) return '$origin$value';
    return '$origin/$value';
  }
}

class _NextAgendaCard extends StatelessWidget {
  const _NextAgendaCard({required this.event, required this.onTap});
  final SchoolEvent? event;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      elevation: 1,
      shadowColor: const Color(0x14164A8C),
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(18),
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            border: Border.all(color: const Color(0xFFE2E8F0)),
          ),
          child: Row(
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(
                  color: const Color(0xFFE8EEFF),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: const Icon(
                  Icons.calendar_month_outlined,
                  color: Color(0xFF1649D8),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Text(
                      'Próxima agenda',
                      style: TextStyle(
                        color: Color(0xFF64748B),
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      event?.title ?? 'Nenhum compromisso agora',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(
                        color: Color(0xFF111827),
                        fontSize: 16,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 2),
                    Text(
                      _details(),
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(color: Color(0xFF64748B)),
                    ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right, color: Color(0xFF94A3B8)),
            ],
          ),
        ),
      ),
    );
  }

  String _details() {
    if (event == null) return 'Toque para abrir o calendário';
    final date = event!.startsAt.toLocal();
    final when = event!.allDay
        ? DateFormat('dd/MM/yyyy').format(date)
        : DateFormat('dd/MM/yyyy • HH:mm').format(date);
    final location = event!.location?.trim();
    return location?.isNotEmpty == true ? '$when • $location' : when;
  }
}

class _EducaClubCard extends StatelessWidget {
  const _EducaClubCard();

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final isTight = constraints.maxWidth < 370;
        final cellWidth = (constraints.maxWidth - 12) / 2;
        final height = cellWidth / (isTight ? 1.02 : 1.18);
        return SizedBox(
          height: height,
          child: Card(
            color: const Color(0xFFEFF6FF),
            child: InkWell(
              onTap: () => context.go('/educaclub'),
              borderRadius: BorderRadius.circular(18),
              child: Padding(
                padding: EdgeInsets.all(isTight ? 12 : 16),
                child: Row(
                  children: [
                    Container(
                      width: 52,
                      height: 52,
                      alignment: Alignment.center,
                      decoration: BoxDecoration(
                        color: const Color(0xFF1649D8).withValues(alpha: .11),
                        borderRadius: BorderRadius.circular(16),
                      ),
                      child: const Icon(
                        Icons.photo_library_rounded,
                        color: Color(0xFF1649D8),
                        size: 28,
                      ),
                    ),
                    const SizedBox(width: 14),
                    const Expanded(
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            'EducaClub',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              height: 1.05,
                              fontSize: 18,
                              fontWeight: FontWeight.w900,
                            ),
                          ),
                          SizedBox(height: 4),
                          Text(
                            'Fotos e atividades da turma',
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(
                              height: 1.15,
                              fontSize: 13,
                              color: Color(0xFF64748B),
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 8),
                    const CircleAvatar(
                      radius: 14,
                      backgroundColor: Color(0x1A1649D8),
                      child: Icon(
                        Icons.arrow_forward_ios,
                        size: 12,
                        color: Color(0xFF1649D8),
                      ),
                    ),
                  ],
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}

class _QuickGrid extends StatelessWidget {
  const _QuickGrid({required this.studentId});
  final int studentId;
  @override
  Widget build(BuildContext context) {
    final items = [
      (
        Icons.bar_chart_rounded,
        'Notas',
        'Consulte as notas e médias',
        '/students/$studentId/grades',
        const Color(0xFF16A34A),
        const Color(0xFFECFDF3),
      ),
      (
        Icons.login_outlined,
        'Entrada e saída',
        'Ver registros de presença',
        '/students/$studentId/attendance',
        const Color(0xFFEA580C),
        const Color(0xFFFFF7ED),
      ),
      (
        Icons.menu_book_outlined,
        'Plano de aula',
        'Veja os conteúdos e atividades',
        '/students/$studentId/lesson-plans',
        const Color(0xFF7C3AED),
        const Color(0xFFF5F3FF),
      ),
      (
        Icons.forum_outlined,
        'Comunicação',
        'Fale com a escola e receba avisos',
        '/students/$studentId/school-communications',
        const Color(0xFF1649D8),
        const Color(0xFFEFF6FF),
      ),
      (
        Icons.fact_check_outlined,
        'Ocorrências',
        'Veja os registros da escola',
        '/students/$studentId/occurrences',
        const Color(0xFFDC2626),
        const Color(0xFFFEF2F2),
      ),
      (
        Icons.badge_outlined,
        'Carteirinha',
        'Documento do aluno para apresentar',
        '/students/$studentId/student-card',
        const Color(0xFF0F766E),
        const Color(0xFFF0FDFA),
      ),
      (
        Icons.folder_open_outlined,
        'Documentos',
        'Arquivos, ficha de saúde e declarações',
        '/students/$studentId/documents',
        const Color(0xFF0369A1),
        const Color(0xFFF0F9FF),
      ),
      (
        Icons.account_balance_wallet_outlined,
        'Financeiro',
        'Mensalidades e pagamentos',
        '/students/$studentId/finance',
        const Color(0xFF0E7490),
        const Color(0xFFF0FDFA),
      ),
      (
        Icons.folder_copy_outlined,
        'Arquivos',
        'Materiais do professor',
        '/students/$studentId/class-files',
        const Color(0xFF2563EB),
        const Color(0xFFEFF6FF),
      ),
      (
        Icons.campaign_outlined,
        'Mural de recados',
        'Avisos do professor',
        '/students/$studentId/notices',
        const Color(0xFF7C3AED),
        const Color(0xFFF5F3FF),
      ),
    ];
    return LayoutBuilder(
      builder: (context, constraints) {
        final isTight = constraints.maxWidth < 370;
        return GridView.builder(
          shrinkWrap: true,
          padding: EdgeInsets.zero,
          physics: const NeverScrollableScrollPhysics(),
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 2,
            childAspectRatio: isTight ? 1.02 : 1.18,
            crossAxisSpacing: 12,
            mainAxisSpacing: 12,
          ),
          itemCount: items.length,
          itemBuilder: (_, i) {
            final item = items[i];
            final isFinance = item.$4.endsWith('/finance');
            return TweenAnimationBuilder<double>(
              duration: Duration(milliseconds: 350 + i * 70),
              curve: Curves.easeOutCubic,
              tween: Tween(begin: 0, end: 1),
              builder: (context, value, child) => Transform.translate(
                offset: Offset(0, 14 * (1 - value)),
                child: Opacity(opacity: value, child: child),
              ),
              child: Card(
                color: item.$6,
                child: InkWell(
                  onTap: () => context.push(item.$4),
                  borderRadius: BorderRadius.circular(18),
                  child: Padding(
                    padding: EdgeInsets.all(isTight ? 12 : 14),
                    child: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Container(
                              width: 46,
                              height: 46,
                              alignment: Alignment.center,
                              decoration: BoxDecoration(
                                color: item.$5.withValues(alpha: .11),
                                borderRadius: BorderRadius.circular(14),
                              ),
                              child: isFinance
                                  ? Image.asset(
                                      'assets/images/lineacash_icon.png',
                                      height: 20,
                                      fit: BoxFit.contain,
                                    )
                                  : _FloatingIcon(
                                      icon: item.$1,
                                      color: item.$5,
                                      size: 27,
                                      delay: Duration(milliseconds: i * 110),
                                    ),
                            ),
                            const Spacer(),
                            CircleAvatar(
                              radius: 13,
                              backgroundColor: item.$5.withValues(alpha: .11),
                              child: Icon(
                                Icons.arrow_forward_ios,
                                size: 12,
                                color: item.$5,
                              ),
                            ),
                          ],
                        ),
                        SizedBox(height: isTight ? 10 : 12),
                        Text(
                          item.$2,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          softWrap: true,
                          style: TextStyle(
                            height: 1.05,
                            fontSize: isTight ? 15 : 16,
                            fontWeight: FontWeight.w900,
                          ),
                        ),
                        const SizedBox(height: 3),
                        Text(
                          item.$3,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            height: 1.15,
                            fontSize: isTight ? 11 : 12,
                            color: const Color(0xFF64748B),
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            );
          },
        );
      },
    );
  }
}

class _FloatingIcon extends StatefulWidget {
  const _FloatingIcon({
    required this.icon,
    required this.color,
    required this.size,
    this.delay = Duration.zero,
  });

  final IconData icon;
  final Color color;
  final double size;
  final Duration delay;

  @override
  State<_FloatingIcon> createState() => _FloatingIconState();
}

class _FloatingIconState extends State<_FloatingIcon>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller;
  late final Animation<double> _animation;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 1250),
    );
    _animation = CurvedAnimation(parent: _controller, curve: Curves.easeInOut);
    Future<void>.delayed(widget.delay, () {
      if (mounted && !MediaQuery.disableAnimationsOf(context)) {
        _controller.repeat(reverse: true);
      }
    });
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => AnimatedBuilder(
    animation: _animation,
    builder: (_, child) {
      final progress = _controller.isAnimating ? _animation.value : .5;
      return Transform.translate(
        offset: Offset(0, -2.5 * progress),
        child: Transform.rotate(
          angle: (progress - .5) * .06,
          child: Transform.scale(scale: .96 + progress * .07, child: child),
        ),
      );
    },
    child: Icon(widget.icon, color: widget.color, size: widget.size),
  );
}

class _RecentActivity extends StatelessWidget {
  const _RecentActivity({required this.items, required this.studentId});
  final List<HomeActivity> items;
  final int studentId;
  @override
  Widget build(BuildContext context) {
    if (items.isEmpty) {
      return const Card(
        child: Padding(
          padding: EdgeInsets.all(24),
          child: Text(
            'Nenhuma atividade recente.',
            textAlign: TextAlign.center,
          ),
        ),
      );
    }
    return Card(
      child: Column(
        children: items
            .map(
              (item) => ListTile(
                onTap: () => _open(context, item),
                leading: CircleAvatar(
                  backgroundColor: _color(item.type).withValues(alpha: .12),
                  child: Icon(_icon(item.type), color: _color(item.type)),
                ),
                title: Text(
                  item.title,
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                subtitle: Text(
                  item.occurredAt == null
                      ? ''
                      : DateFormat(
                          'dd/MM/yyyy HH:mm',
                        ).format(item.occurredAt!.toLocal()),
                ),
                trailing: const Icon(Icons.chevron_right),
              ),
            )
            .toList(),
      ),
    );
  }

  void _open(BuildContext context, HomeActivity item) {
    switch (item.type) {
      case 'attendance':
        context.push('/students/$studentId/attendance');
        return;
      case 'exam':
        context.push('/students/$studentId/exams');
        return;
      case 'communication':
        context.push('/students/$studentId${item.route}');
        return;
      default:
        context.push('/notifications');
        return;
    }
  }

  IconData _icon(String type) => switch (type) {
    'attendance' => Icons.school,
    'exam' => Icons.star,
    'communication' => Icons.campaign,
    _ => Icons.notifications,
  };
  Color _color(String type) => switch (type) {
    'attendance' => Colors.green,
    'exam' => Colors.orange,
    'communication' => Colors.blue,
    _ => Colors.grey,
  };
}

class _Error extends StatelessWidget {
  const _Error({required this.onRetry});
  final VoidCallback onRetry;
  @override
  Widget build(BuildContext context) => Card(
    child: ListTile(
      leading: const Icon(Icons.sync_problem),
      title: const Text('Agenda indisponível'),
      trailing: IconButton(onPressed: onRetry, icon: const Icon(Icons.refresh)),
    ),
  );
}
