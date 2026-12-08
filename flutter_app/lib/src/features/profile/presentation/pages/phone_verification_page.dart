import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';
import '../../../auth/presentation/cubit/auth_cubit.dart';
import '../../../../core/api/laravel_api_client.dart';
import '../../../../core/api/laravel_auth_service.dart';

class PhoneVerificationPage extends StatefulWidget {
  const PhoneVerificationPage({super.key});

  @override
  State<PhoneVerificationPage> createState() => _PhoneVerificationPageState();
}

class _PhoneVerificationPageState extends State<PhoneVerificationPage> {
  final _phone = TextEditingController();
  final _otp = TextEditingController();
  final _formKey = GlobalKey<FormState>();
  int? _challengeId;
  bool _otpSent = false;
  bool _verifying = false;
  String? _error;
  final LaravelAuthService _authService = LaravelAuthService(
    LaravelApiClient(),
  );

  @override
  void initState() {
    super.initState();
    final current = context.read<AuthCubit>().state.appUser?.phoneNumber;
    if (current != null && current.isNotEmpty) {
      _phone.text = current;
    }
  }

  @override
  void dispose() {
    _phone.dispose();
    _otp.dispose();
    super.dispose();
  }

  /// Requests a real server-side OTP challenge. The code is delivered by
  /// SMS (or logged in local/testing only) and is never shown in the app.
  /// Previously this page generated the OTP locally and "verified" it
  /// client-side — that accepted any code the app itself had generated
  /// and never proved ownership of the number, so it was removed.
  Future<void> _sendOtp() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _error = null;
      _otpSent = false;
    });
    try {
      final challengeId = await _authService.requestPhoneChallenge(
        phoneNumber: _phone.text.trim(),
      );
      if (!mounted) return;
      setState(() {
        _challengeId = challengeId;
        _otpSent = true;
      });
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('OTP sent')));
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  Future<void> _verify() async {
    final challengeId = _challengeId;
    if (challengeId == null) return;
    setState(() {
      _verifying = true;
      _error = null;
    });
    try {
      final user = await _authService.verifyPhoneWithChallenge(
        challengeId: challengeId,
        code: _otp.text.trim(),
      );
      if (!mounted) return;
      await context.read<AuthCubit>().updateAppUser(user);
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(const SnackBar(content: Text('Phone verified')));
      context.pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _verifying = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final verified =
        context.watch<AuthCubit>().state.appUser?.phoneVerified ?? false;
    return Scaffold(
      appBar: AppBar(title: const Text('Verify Phone')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (verified)
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Colors.green.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: const Row(
                    children: [
                      Icon(Icons.verified, color: Colors.green),
                      SizedBox(width: 8),
                      Text('Your phone is verified'),
                    ],
                  ),
                )
              else
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Colors.orange.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: const Row(
                    children: [
                      Icon(Icons.warning_amber_rounded, color: Colors.orange),
                      SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Phone verification adds trust and unlocks features.',
                        ),
                      ),
                    ],
                  ),
                ),
              const SizedBox(height: 24),
              if (_error != null)
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: Colors.red.withValues(alpha: 0.1),
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.error_outline, color: Colors.red),
                      const SizedBox(width: 8),
                      Expanded(child: Text(_error!)),
                    ],
                  ),
                ),
              if (_error != null) const SizedBox(height: 12),
              TextFormField(
                controller: _phone,
                keyboardType: TextInputType.phone,
                decoration: const InputDecoration(
                  labelText: 'Phone number',
                  border: OutlineInputBorder(),
                  prefixIcon: Icon(Icons.phone),
                ),
                validator: (v) => v == null || v.trim().length < 6
                    ? 'Enter a valid phone'
                    : null,
              ),
              const SizedBox(height: 12),
              ElevatedButton.icon(
                onPressed: _otpSent ? null : _sendOtp,
                icon: const Icon(Icons.sms_outlined),
                label: const Text('Send OTP'),
              ),
              if (_otpSent) ...[
                const SizedBox(height: 24),
                TextFormField(
                  controller: _otp,
                  keyboardType: TextInputType.number,
                  maxLength: 6,
                  decoration: const InputDecoration(
                    labelText: 'Enter 6-digit OTP',
                    border: OutlineInputBorder(),
                  ),
                ),
                ElevatedButton.icon(
                  onPressed: _verifying ? null : _verify,
                  icon: _verifying
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Icon(Icons.check),
                  label: const Text('Verify'),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}
