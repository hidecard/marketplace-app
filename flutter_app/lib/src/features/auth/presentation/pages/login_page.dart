import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import '../../../../../l10n/gen/app_localizations.dart';
import '../cubit/auth_cubit.dart';

class LoginPage extends StatefulWidget {
  const LoginPage({super.key});

  @override
  State<LoginPage> createState() => _LoginPageState();
}

enum _AuthMode { email, phone }

class _LoginPageState extends State<LoginPage> {
  final _emailCtrl = TextEditingController();
  final _passwordCtrl = TextEditingController();
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _otpCtrl = TextEditingController();
  bool _isRegister = false;
  _AuthMode _mode = _AuthMode.email;

  @override
  void dispose() {
    _emailCtrl.dispose();
    _passwordCtrl.dispose();
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _otpCtrl.dispose();
    super.dispose();
  }

  void _submit() {
    final auth = context.read<AuthCubit>();
    if (_mode == _AuthMode.phone) {
      if (auth.state.pendingPhoneNumber == null) {
        auth.sendPhoneOtp(_phoneCtrl.text.trim());
      } else {
        auth.verifyPhoneOtp(_otpCtrl.text.trim());
      }
      return;
    }
    if (_isRegister) {
      auth.signUpWithEmailAndPassword(
        _emailCtrl.text.trim(),
        _passwordCtrl.text,
        _nameCtrl.text.trim().isEmpty ? 'User' : _nameCtrl.text.trim(),
      );
    } else {
      auth.signInWithEmailAndPassword(
        _emailCtrl.text.trim(),
        _passwordCtrl.text,
      );
    }
  }

  void _forgotPassword() {
    final l10n = AppLocalizations.of(context)!;
    final email = _emailCtrl.text.trim();
    if (email.isEmpty) {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(l10n.enterEmailFirst)));
      return;
    }
    context.read<AuthCubit>().sendPasswordReset(email);
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    return Scaffold(
      body: BlocConsumer<AuthCubit, AuthState>(
        listener: (context, state) {
          if (state.error != null) {
            ScaffoldMessenger.of(
              context,
            ).showSnackBar(SnackBar(content: Text(state.error!)));
          }
          if (state.isAuthenticated) {
            if (state.isAdmin) {
              context.go('/admin');
            } else if (state.shop != null) {
              context.go('/business');
            } else {
              context.go('/');
            }
          }
        },
        builder: (context, state) {
          return SafeArea(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(24),
              child: Column(
                children: [
                  const SizedBox(height: 60),
                  const Icon(
                    Icons.storefront,
                    size: 80,
                    color: Color(0xFF2563EB),
                  ),
                  const SizedBox(height: 24),
                  Text(
                    l10n.appTitle,
                    style: const TextStyle(
                      fontSize: 32,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
                  const SizedBox(height: 24),
                  SegmentedButton<_AuthMode>(
                    segments: [
                      ButtonSegment(
                        value: _AuthMode.email,
                        label: Text(l10n.email),
                        icon: const Icon(Icons.email_outlined),
                      ),
                      ButtonSegment(
                        value: _AuthMode.phone,
                        label: Text(l10n.phone),
                        icon: const Icon(Icons.phone_outlined),
                      ),
                    ],
                    selected: {_mode},
                    onSelectionChanged: (s) {
                      setState(() {
                        _mode = s.first;
                        context.read<AuthCubit>().clearError();
                      });
                    },
                  ),
                  const SizedBox(height: 24),
                  if (_mode == _AuthMode.email)
                    ..._buildEmailFields(state, l10n),
                  if (_mode == _AuthMode.phone)
                    ..._buildPhoneFields(state, l10n),
                  const SizedBox(height: 24),
                  SizedBox(
                    width: double.infinity,
                    child: ElevatedButton(
                      onPressed: state.isLoading ? null : _submit,
                      style: ElevatedButton.styleFrom(
                        backgroundColor: const Color(0xFF2563EB),
                        foregroundColor: Colors.white,
                        padding: const EdgeInsets.symmetric(vertical: 14),
                      ),
                      child: state.isLoading
                          ? const SizedBox(
                              width: 20,
                              height: 20,
                              child: CircularProgressIndicator(
                                color: Colors.white,
                                strokeWidth: 2,
                              ),
                            )
                          : Text(_submitLabel(state, l10n)),
                    ),
                  ),
                  if (_mode == _AuthMode.email) ...[
                    const SizedBox(height: 8),
                    Align(
                      alignment: Alignment.centerRight,
                      child: TextButton(
                        onPressed: _forgotPassword,
                        child: Text(l10n.forgotPassword),
                      ),
                    ),
                    TextButton(
                      onPressed: () =>
                          setState(() => _isRegister = !_isRegister),
                      child: Text(
                        _isRegister
                            ? l10n.alreadyHaveAccount
                            : l10n.dontHaveAccount,
                      ),
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      ),
    );
  }

  String _submitLabel(AuthState state, AppLocalizations l10n) {
    if (_mode == _AuthMode.phone) {
      return state.pendingPhoneNumber == null ? l10n.sendOtp : l10n.verifyOtp;
    }
    return _isRegister ? l10n.signUp : l10n.login;
  }

  List<Widget> _buildEmailFields(AuthState state, AppLocalizations l10n) {
    return [
      if (_isRegister)
        Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: TextField(
            controller: _nameCtrl,
            decoration: InputDecoration(
              labelText: l10n.name,
              prefixIcon: const Icon(Icons.person_outlined),
            ),
          ),
        ),
      TextField(
        controller: _emailCtrl,
        keyboardType: TextInputType.emailAddress,
        autocorrect: false,
        decoration: InputDecoration(
          labelText: l10n.email,
          prefixIcon: const Icon(Icons.email_outlined),
        ),
      ),
      const SizedBox(height: 16),
      TextField(
        controller: _passwordCtrl,
        obscureText: true,
        decoration: InputDecoration(
          labelText: l10n.password,
          prefixIcon: const Icon(Icons.lock_outlined),
        ),
      ),
    ];
  }

  List<Widget> _buildPhoneFields(AuthState state, AppLocalizations l10n) {
    final otpSent = state.pendingPhoneNumber != null;
    return [
      TextField(
        controller: _phoneCtrl,
        keyboardType: TextInputType.phone,
        enabled: !otpSent,
        decoration: InputDecoration(
          labelText: l10n.phone,
          prefixIcon: const Icon(Icons.phone_outlined),
          hintText: '+95...',
        ),
      ),
      if (otpSent) ...[
        const SizedBox(height: 16),
        TextField(
          controller: _otpCtrl,
          keyboardType: TextInputType.number,
          maxLength: 6,
          decoration: InputDecoration(
            labelText: l10n.sixDigitCode,
            prefixIcon: const Icon(Icons.sms_outlined),
          ),
        ),
        Align(
          alignment: Alignment.centerRight,
          child: TextButton(
            onPressed: () =>
                context.read<AuthCubit>().sendPhoneOtp(_phoneCtrl.text.trim()),
            child: Text(l10n.resendCode),
          ),
        ),
      ],
    ];
  }
}
