import 'package:app_shared/app_shared.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  group('SchoolLinkIntent.parse', () {
    test('código digitado', () {
      expect(
        SchoolLinkIntent.parse('  ABC123 '),
        const SchoolLinkIntent(code: 'ABC123'),
      );
    });

    test('deep link educa://', () {
      expect(
        SchoolLinkIntent.parse('educa://vincular/escola/ABC123'),
        const SchoolLinkIntent(code: 'ABC123'),
      );
    });

    test('https do domínio do app', () {
      expect(
        SchoolLinkIntent.parse(
          'https://app.educatudo.com/vincular/escola/ABC123?x=1',
        ),
        const SchoolLinkIntent(code: 'ABC123'),
      );
    });

    test('convite por caminho e por query', () {
      expect(
        SchoolLinkIntent.parse('educa://vincular/convite/tok_9'),
        const SchoolLinkIntent(inviteToken: 'tok_9'),
      );
      expect(
        SchoolLinkIntent.parse(
          'https://app.educatudo.com/vincular?code=ESC1&invite=tok_9',
        ),
        const SchoolLinkIntent(code: 'ESC1', inviteToken: 'tok_9'),
      );
      const token =
          'c49e47041d75aaa0c31c18e5d7b736650f1ea9b3bd50023f';
      expect(
        SchoolLinkIntent.parse(token),
        const SchoolLinkIntent(inviteToken: token),
      );
      expect(
        SchoolLinkIntent.parse('https://app.educatudo.com/convite/$token'),
        const SchoolLinkIntent(inviteToken: token),
      );
      expect(
        SchoolLinkIntent.parse(
          'educa://vincular/convite/$token?code=7FA57JDR',
        ),
        const SchoolLinkIntent(code: '7FA57JDR', inviteToken: token),
      );
      expect(SchoolLinkIntent.extractInviteToken(token), token);
      expect(
        SchoolLinkIntent.extractInviteToken(
          'https://app.educatudo.com/convite/$token',
        ),
        token,
      );
    });

    test('rejeita host estranho, esquema estranho e lixo', () {
      expect(
        SchoolLinkIntent.parse('https://evil.test/vincular/escola/X'),
        isNull,
      );
      expect(SchoolLinkIntent.parse('ftp://vincular/escola/X'), isNull);
      expect(SchoolLinkIntent.parse(''), isNull);
      expect(SchoolLinkIntent.parse('a b c'), isNull);
      expect(SchoolLinkIntent.parse(null), isNull);
    });

    test('location para o router', () {
      expect(
        const SchoolLinkIntent(code: 'ABC123').location,
        '/escolas/vincular?code=ABC123',
      );
    });
  });

  group('SchoolPalette', () {
    test('lê hex e deriva cores ausentes', () {
      final palette = SchoolPalette.fromJson({'primary': '#B91C1C'})!;
      final theme = palette.applyTo(ProductTheme.appEduca);
      expect(theme.primary, const Color(0xFFB91C1C));
      expect(theme.navy, isNot(ProductTheme.appEduca.navy));
    });

    test('sem primária válida mantém a marca Educa', () {
      expect(SchoolPalette.fromJson({'primary': 'azul'}), isNull);
      expect(SchoolPalette.fromJson(null), isNull);
    });

    test('primária clara demais é escurecida para contraste', () {
      final theme = const SchoolPalette(
        primary: Color(0xFFFFFF00),
      ).applyTo(ProductTheme.appEduca);
      expect(theme.primary.computeLuminance(), lessThan(0.4));
    });
  });
}
