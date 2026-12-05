import 'package:flutter/material.dart';

import '../../../core/widgets/family_header.dart';

class FinancePage extends StatelessWidget {
  const FinancePage({required this.studentId, super.key});

  final int studentId;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      key: ValueKey(studentId),
      backgroundColor: const Color(0xFFF3F6FC),
      appBar: const FamilyHeader(
        title: 'Financeiro',
        subtitle: 'LineaCash',
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(20, 24, 20, 110),
        children: const [_LineaCashCard()],
      ),
    );
  }
}

class _LineaCashCard extends StatelessWidget {
  const _LineaCashCard();

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(24, 32, 24, 32),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(24),
      ),
      child: const Column(
        children: [
          Image(
            image: AssetImage('assets/images/lineacash_logo.png'),
            height: 52,
            fit: BoxFit.contain,
          ),
          SizedBox(height: 24),
          Text(
            'Nenhuma fatura',
            textAlign: TextAlign.center,
            style: TextStyle(
              color: Color(0xFF0F2B6D),
              fontSize: 20,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    );
  }
}
