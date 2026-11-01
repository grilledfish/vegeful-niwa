import 'package:flutter_test/flutter_test.dart';
import 'package:vegeful_recipe_market/features/auth/data/auth_repository.dart';
import 'package:vegeful_recipe_market/features/auth/domain/app_user.dart';
import 'package:vegeful_recipe_market/features/auth/presentation/auth_controller.dart';

class FakeAuthRepository implements AuthRepository {
  AppUser? restored;
  bool loggedOut = false;

  @override
  Future<AppUser> login(
          {required String loginId, required String password}) async =>
      AppUser(id: '1', name: '利用者', email: loginId);

  @override
  Future<void> logout() async => loggedOut = true;

  @override
  Future<AppUser?> restore() async => restored;
}

void main() {
  test('restores authenticated session', () async {
    final repository = FakeAuthRepository()
      ..restored =
          const AppUser(id: '1', name: '利用者', email: 'user@example.jp');
    final controller = AuthController(repository);

    await controller.restore();

    expect(controller.state.status, AuthStatus.authenticated);
    expect(controller.state.user?.name, '利用者');
  });

  test('login and logout update state', () async {
    final repository = FakeAuthRepository();
    final controller = AuthController(repository);

    expect(await controller.login('user@example.jp', 'password'), isTrue);
    expect(controller.state.status, AuthStatus.authenticated);
    await controller.logout();
    expect(repository.loggedOut, isTrue);
    expect(controller.state.status, AuthStatus.unauthenticated);
  });
}
