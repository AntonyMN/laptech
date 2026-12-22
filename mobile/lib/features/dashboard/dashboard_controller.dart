import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/services/admin_notification_service.dart';
import '../blog/blog_repository.dart';
import 'dashboard_repository.dart';

class DashboardState {
  final bool isLoading;
  final DashboardData? data;
  final String? errorMessage;

  const DashboardState({
    this.isLoading = false,
    this.data,
    this.errorMessage,
  });

  DashboardState copyWith({
    bool? isLoading,
    DashboardData? data,
    String? errorMessage,
    bool clearError = false,
  }) {
    return DashboardState(
      isLoading: isLoading ?? this.isLoading,
      data: data ?? this.data,
      errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
    );
  }
}

final dashboardRepositoryProvider = Provider<DashboardRepository>((ref) {
  return DashboardRepository();
});

class DashboardController extends StateNotifier<DashboardState> {
  final DashboardRepository _repo;
  final BlogRepository _blogRepo = BlogRepository();

  DashboardController(this._repo) : super(const DashboardState());

  Future<void> fetchDashboard() async {
    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final data = await _repo.getDashboardData();
      state = state.copyWith(isLoading: false, data: data);

      for (final draft in data.pendingBlogDrafts) {
        final minsLeft = (draft.remainingDuration.inSeconds / 60).ceil().clamp(1, 1440);
        AdminNotificationService.instance.notifyDraftIfNew(
          postId: draft.id,
          title: draft.title,
          minutesRemaining: minsLeft,
        );
      }
    } catch (e) {
      state = state.copyWith(
        isLoading: false,
        errorMessage: 'Unable to load dashboard. Check your server connection.',
      );
    }
  }

  Future<bool> stopBlogCountdown(int postId) async {
    try {
      await _blogRepo.cancelAutoPublish(postId);
      await fetchDashboard();
      return true;
    } catch (_) {
      return false;
    }
  }

  Future<bool> publishBlogNow(int postId) async {
    try {
      await _blogRepo.togglePublish(postId);
      await fetchDashboard();
      return true;
    } catch (_) {
      return false;
    }
  }
}

final dashboardControllerProvider = StateNotifierProvider<DashboardController, DashboardState>((ref) {
  final repo = ref.watch(dashboardRepositoryProvider);
  return DashboardController(repo);
});
