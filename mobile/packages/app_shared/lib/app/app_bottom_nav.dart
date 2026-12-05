import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../features/students/presentation/selected_student_controller.dart';

class AppShell extends ConsumerWidget {
  const AppShell({required this.location, required this.child, super.key});

  final String location;
  final Widget child;

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
    backgroundColor: const Color(0xFFF3F6FC),
    body: child,
    bottomNavigationBar: _AppBottomNav(
      location: location,
      studentId: ref.watch(selectedStudentProvider)?.id,
    ),
  );
}

class _AppBottomNav extends StatelessWidget {
  const _AppBottomNav({required this.location, required this.studentId});

  final String location;
  final int? studentId;

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    const barHeight = 64.0;
    const lift = 26.0;
    final home = location == '/home';
    final academic =
        location.contains('/grades') ||
        location.contains('/performance') ||
        location.contains('/exams') ||
        location.contains('/report-card') ||
        location.contains('/journeys') ||
        location.contains('/writing') ||
        location.contains('/exercises') ||
        location.contains('/finance');
    final communication =
        location.contains('/school-communications') ||
        location.contains('/notices') ||
        location.contains('/class-files') ||
        location == '/notifications';
    final agenda = location.contains('/calendar');

    return SizedBox(
      height: barHeight + lift + bottom,
      child: Stack(
        children: [
          Positioned(
            left: 0,
            right: 0,
            bottom: 0,
            height: barHeight + bottom,
            child: const CustomPaint(painter: _NotchedBarPainter()),
          ),
          Positioned(
            left: 8,
            right: 8,
            bottom: bottom,
            height: barHeight,
            child: Row(
              children: [
                _NavItem(
                  icon: Icons.home_outlined,
                  selectedIcon: Icons.home_rounded,
                  label: 'Início',
                  selected: home,
                  onTap: () => context.go('/home'),
                ),
                _NavItem(
                  icon: Icons.bar_chart_rounded,
                  selectedIcon: Icons.bar_chart_rounded,
                  label: 'Notas',
                  selected: academic,
                  onTap: () => _go(context, '/grades'),
                ),
                SizedBox(
                  width: 64,
                  child: Align(
                    alignment: Alignment.bottomCenter,
                    child: Padding(
                      padding: const EdgeInsets.only(bottom: 8),
                      child: Text(
                        'Agenda',
                        style: TextStyle(
                          fontSize: 10,
                          fontWeight: agenda ? FontWeight.w800 : FontWeight.w600,
                          color: agenda
                              ? const Color(0xFF1649D8)
                              : const Color(0xFF8B97AE),
                        ),
                      ),
                    ),
                  ),
                ),
                _NavItem(
                  icon: Icons.forum_outlined,
                  selectedIcon: Icons.forum,
                  label: 'Comunicação',
                  selected: communication,
                  onTap: () => _go(context, '/school-communications'),
                ),
                _NavItem(
                  icon: Icons.add,
                  selectedIcon: Icons.add,
                  label: 'Mais',
                  selected: false,
                  onTap: () => _more(context),
                ),
              ],
            ),
          ),
          Positioned(
            top: 0,
            left: 0,
            right: 0,
            child: Center(
              child: _AgendaButton(
                selected: agenda,
                onTap: () => _go(context, '/calendar'),
              ),
            ),
          ),
        ],
      ),
    );
  }

  void _more(BuildContext context) {
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (sheetContext) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(8, 8, 8, 8),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 40,
                height: 4,
                margin: const EdgeInsets.only(bottom: 8),
                decoration: BoxDecoration(
                  color: const Color(0xFFE2E8F0),
                  borderRadius: BorderRadius.circular(4),
                ),
              ),
              _SheetItem(
                icon: Icons.login_outlined,
                title: 'Entrada e saída',
                onTap: () {
                  Navigator.pop(sheetContext);
                  _go(context, '/attendance');
                },
              ),
              _SheetItem(
                icon: Icons.menu_book_outlined,
                title: 'Plano de aula',
                onTap: () {
                  Navigator.pop(sheetContext);
                  _go(context, '/lesson-plans');
                },
              ),
              _SheetItem(
                icon: Icons.fact_check_outlined,
                title: 'Ocorrências',
                onTap: () {
                  Navigator.pop(sheetContext);
                  _go(context, '/occurrences');
                },
              ),
              _SheetItem(
                icon: Icons.account_balance_wallet_outlined,
                title: 'Financeiro',
                onTap: () {
                  Navigator.pop(sheetContext);
                  _go(context, '/finance');
                },
              ),
              _SheetItem(
                icon: Icons.folder_open_outlined,
                title: 'Documentos',
                onTap: () {
                  Navigator.pop(sheetContext);
                  _go(context, '/documents');
                },
              ),
              _SheetItem(
                icon: Icons.badge_outlined,
                title: 'Carteirinha',
                onTap: () {
                  Navigator.pop(sheetContext);
                  _go(context, '/student-card');
                },
              ),
              const Divider(height: 8),
              _SheetItem(
                icon: Icons.swap_horiz,
                title: 'Trocar aluno',
                onTap: () {
                  Navigator.pop(sheetContext);
                  context.go('/students');
                },
              ),
            ],
          ),
        ),
      ),
    );
  }

  void _go(BuildContext context, String suffix) {
    final id = studentId;
    if (id == null) {
      context.go('/students');
      return;
    }
    context.go('/students/$id$suffix');
  }
}

class _AgendaButton extends StatelessWidget {
  const _AgendaButton({required this.selected, required this.onTap});

  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Semantics(
      button: true,
      selected: selected,
      label: 'Agenda',
      child: Material(
        color: const Color(0xFF1649D8),
        elevation: 8,
        shadowColor: const Color(0x661649D8),
        shape: const CircleBorder(),
        child: InkWell(
          customBorder: const CircleBorder(),
          onTap: onTap,
          child: SizedBox(
            width: 58,
            height: 58,
            child: Icon(
              selected ? Icons.calendar_month : Icons.calendar_month_outlined,
              color: Colors.white,
              size: 28,
            ),
          ),
        ),
      ),
    );
  }
}

class _NavItem extends StatelessWidget {
  const _NavItem({
    required this.icon,
    required this.selectedIcon,
    required this.label,
    required this.selected,
    required this.onTap,
  });

  final IconData icon;
  final IconData selectedIcon;
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final color = selected ? const Color(0xFF1649D8) : const Color(0xFF8B97AE);
    return Expanded(
      child: Semantics(
        button: true,
        selected: selected,
        label: label,
        child: InkWell(
          onTap: onTap,
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              AnimatedContainer(
                duration: const Duration(milliseconds: 180),
                height: 3,
                width: selected ? 18 : 0,
                decoration: BoxDecoration(
                  color: const Color(0xFF1649D8),
                  borderRadius: BorderRadius.circular(2),
                ),
              ),
              const SizedBox(height: 8),
              Icon(selected ? selectedIcon : icon, color: color, size: 24),
              const SizedBox(height: 2),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 10,
                  fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
                  color: color,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _SheetItem extends StatelessWidget {
  const _SheetItem({
    required this.icon,
    required this.title,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      leading: Icon(icon, color: const Color(0xFF1649D8)),
      title: Text(
        title,
        style: const TextStyle(fontWeight: FontWeight.w700),
      ),
      onTap: onTap,
    );
  }
}

class _NotchedBarPainter extends CustomPainter {
  const _NotchedBarPainter();

  @override
  void paint(Canvas canvas, Size size) {
    const corner = 26.0;
    const notchRadius = 36.0;
    final center = size.width / 2;
    final path = Path()
      ..moveTo(0, corner)
      ..quadraticBezierTo(0, 0, corner, 0)
      ..lineTo(center - notchRadius - 18, 0)
      ..cubicTo(
        center - notchRadius - 4,
        0,
        center - notchRadius + 2,
        10,
        center - notchRadius + 12,
        22,
      )
      ..arcToPoint(
        Offset(center + notchRadius - 12, 22),
        radius: const Radius.circular(notchRadius),
        clockwise: false,
      )
      ..cubicTo(
        center + notchRadius - 2,
        10,
        center + notchRadius + 4,
        0,
        center + notchRadius + 18,
        0,
      )
      ..lineTo(size.width - corner, 0)
      ..quadraticBezierTo(size.width, 0, size.width, corner)
      ..lineTo(size.width, size.height)
      ..lineTo(0, size.height)
      ..close();

    canvas.drawShadow(path, const Color(0xFF0F172A), 18, false);
    canvas.drawPath(path, Paint()..color = Colors.white);
  }

  @override
  bool shouldRepaint(covariant _NotchedBarPainter oldDelegate) => false;
}
