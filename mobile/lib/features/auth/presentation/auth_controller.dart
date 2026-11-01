import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers.dart';
import '../data/auth_repository.dart';
import '../domain/app_user.dart';

enum AuthStatus {
  checking,
  unauthenticated,
  authenticated,
  reauthenticationRequired
}

class AuthState {
  const AuthState({required this.status, this.user, this.error});

  const AuthState.checking() : this(status: AuthStatus.checking);

  final AuthStatus status;
  final AppUser? user;
  final Object? error;
}

final authControllerProvider =
    StateNotifierProvider<AuthController, AuthState>((ref) {
  return AuthController(ref.watch(authRepositoryProvider))..restore();
});

class AuthController extends StateNotifier<AuthState> {
  AuthController(this._repository) : super(const AuthState.checking());

  final AuthRepository _repository;

  Future<void> restore() async {
    state = const AuthState.checking();
    try {
      final user = await _repository.restore();
      state = AuthState(
        status: user == null
            ? AuthStatus.unauthenticated
            : AuthStatus.authenticated,
        user: user,
      );
    } catch (error) {
      state =
          AuthState(status: AuthStatus.reauthenticationRequired, error: error);
    }
  }

  Future<bool> login(String loginId, String password) async {
    state = const AuthState.checking();
    try {
      final user =
          await _repository.login(loginId: loginId, password: password);
      state = AuthState(status: AuthStatus.authenticated, user: user);
      return true;
    } catch (error) {
      state = AuthState(status: AuthStatus.unauthenticated, error: error);
      return false;
    }
  }

  Future<void> logout() async {
    await _repository.logout();
    state = const AuthState(status: AuthStatus.unauthenticated);
  }
}
