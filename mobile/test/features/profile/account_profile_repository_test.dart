import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/features/profile/data/account_profile_repository.dart';
import 'package:vegeful_recipe_market/features/profile/domain/account_profile.dart';

void main() {
  test('demo repository saves private account information', () async {
    final repository = DemoAccountProfileRepository();

    await repository.save(const AccountProfile(
      email: 'user@example.jp',
      fullName: '丹羽 みどり',
      birthDate: '1990-10-15',
      gender: 'PREFER_NOT_TO_SAY',
      postalCode: '030-0801',
      prefecture: '青森県',
      city: '青森市',
      addressLine: '新町1-1-1',
    ));

    final profile = await repository.fetch();
    expect(profile.email, 'user@example.jp');
    expect(profile.fullName, '丹羽 みどり');
    expect(profile.city, '青森市');
  });

  test('demo repository requires email and full name', () async {
    final repository = DemoAccountProfileRepository();
    expect(
      () => repository.save(const AccountProfile(email: '', fullName: '')),
      throwsA(isA<FormatException>()),
    );
  });
}
