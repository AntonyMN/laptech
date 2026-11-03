import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../core/models/product_model.dart';
import '../../core/services/ai_task_service.dart';
import '../../core/theme/app_colors.dart';
import '../../core/utils/currency_formatter.dart';
import 'products_controller.dart';

class AiBulkEditDialog extends ConsumerStatefulWidget {
  final List<ProductModel> selectedProducts;

  const AiBulkEditDialog({super.key, required this.selectedProducts});

  @override
  ConsumerState<AiBulkEditDialog> createState() => _AiBulkEditDialogState();
}

class _AiBulkEditDialogState extends ConsumerState<AiBulkEditDialog> {
  int _currentStep = 0; // 0: Review Selected, 1: Instructions, 2: Run, 3: Diff Review

  final _instructionsController = TextEditingController();

  bool _isGenerating = false;
  int _progress = 0;
  String _statusMessage = 'Initializing Gemini transformation...';
  String? _errorMessage;

  List<Map<String, dynamic>> _diffItems = [];
  bool _isCommitting = false;

  @override
  void dispose() {
    _instructionsController.dispose();
    super.dispose();
  }

  Future<void> _startBulkEdit() async {
    if (_instructionsController.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Please enter editing instructions for Gemini.')),
      );
      return;
    }

    setState(() {
      _currentStep = 2;
      _isGenerating = true;
      _progress = 10;
      _statusMessage = 'Submitting bulk edit task...';
      _errorMessage = null;
    });

    try {
      final repo = ref.read(productsRepositoryProvider);
      final productIds = widget.selectedProducts.map((p) => p.id).toList();

      final taskId = await repo.startAiBulkEdit(
        productIds: productIds,
        instructions: _instructionsController.text.trim(),
      );

      final result = await AiTaskService.instance.waitForTask(
        taskId: taskId,
        onProgress: (p, msg) {
          if (mounted) {
            setState(() {
              _progress = p;
              _statusMessage = msg;
            });
          }
        },
      );

      final items = (result['items'] as List? ?? []).map((item) {
        final map = Map<String, dynamic>.from(item as Map);
        map['approved'] = true;
        return map;
      }).toList();

      if (mounted) {
        setState(() {
          _diffItems = items;
          _isGenerating = false;
          _currentStep = 3;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _isGenerating = false;
          _errorMessage = e.toString().replaceFirst('Exception: ', '');
        });
      }
    }
  }

  Future<void> _commitBulkEdit() async {
    final approvedList = _diffItems.where((item) => item['approved'] == true).toList();
    if (approvedList.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('No changes approved to save.')),
      );
      return;
    }

    setState(() => _isCommitting = true);

    try {
      final repo = ref.read(productsRepositoryProvider);
      final res = await repo.commitAiBulkEdit(approvedList);

      await ref.read(productsControllerProvider.notifier).fetchProducts();

      if (mounted) {
        Navigator.of(context).pop();
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.success,
            content: Text(res['message']?.toString() ?? 'Bulk changes committed successfully!'),
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(backgroundColor: AppColors.danger, content: Text('Bulk commit failed: $e')),
        );
      }
    } finally {
      if (mounted) setState(() => _isCommitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Dialog.fullscreen(
      child: Scaffold(
        backgroundColor: AppColors.darkPage,
        appBar: AppBar(
          title: const Row(
            children: [
              Icon(Icons.auto_fix_high, color: AppColors.primaryBright, size: 20),
              SizedBox(width: 8),
              Text('Bulk Edit with AI'),
            ],
          ),
          leading: IconButton(
            icon: const Icon(Icons.close),
            onPressed: () => Navigator.of(context).pop(),
          ),
          bottom: PreferredSize(
            preferredSize: const Size.fromHeight(40),
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              color: AppColors.darkSurface,
              child: Row(
                mainAxisAlignment: MainAxisAlignment.spaceAround,
                children: [
                  _stepIndicator(0, '1. Selection'),
                  _stepIndicator(1, '2. Prompt'),
                  _stepIndicator(2, '3. Processing'),
                  _stepIndicator(3, '4. Diffs'),
                ],
              ),
            ),
          ),
        ),
        body: _buildStepContent(),
      ),
    );
  }

  Widget _stepIndicator(int stepIndex, String title) {
    final isDone = _currentStep > stepIndex;
    final isCurrent = _currentStep == stepIndex;
    return Row(
      children: [
        Container(
          width: 22,
          height: 22,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: isCurrent
                ? AppColors.primary
                : isDone
                    ? AppColors.success
                    : AppColors.darkSurfaceMuted,
          ),
          child: Center(
            child: isDone
                ? const Icon(Icons.check, size: 14, color: Colors.white)
                : Text(
                    '${stepIndex + 1}',
                    style: TextStyle(
                      color: isCurrent ? Colors.white : AppColors.darkMuted,
                      fontSize: 11,
                      fontWeight: FontWeight.bold,
                    ),
                  ),
          ),
        ),
        const SizedBox(width: 6),
        Text(
          title,
          style: TextStyle(
            color: isCurrent ? Colors.white : AppColors.darkMuted,
            fontSize: 12,
            fontWeight: isCurrent ? FontWeight.bold : FontWeight.normal,
          ),
        ),
      ],
    );
  }

  Widget _buildStepContent() {
    switch (_currentStep) {
      case 0:
        return _buildStep1Selection();
      case 1:
        return _buildStep2Prompt();
      case 2:
        return _buildStep3Progress();
      case 3:
        return _buildStep4Diffs();
      default:
        return const SizedBox();
    }
  }

  // STEP 1: SELECTION
  Widget _buildStep1Selection() {
    return Column(
      children: [
        Container(
          padding: const EdgeInsets.all(16),
          color: AppColors.darkSurface,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Selected Products (${widget.selectedProducts.length})',
                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 15),
              ),
              const Text(
                'Ready for bulk transform',
                style: TextStyle(color: AppColors.darkMuted, fontSize: 12),
              ),
            ],
          ),
        ),
        Expanded(
          child: ListView.builder(
            padding: const EdgeInsets.all(16),
            itemCount: widget.selectedProducts.length,
            itemBuilder: (ctx, index) {
              final p = widget.selectedProducts[index];
              return Container(
                margin: const EdgeInsets.only(bottom: 10),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: AppColors.darkSurface,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: AppColors.darkBorder),
                ),
                child: Row(
                  children: [
                    const Icon(Icons.check_circle, color: AppColors.primary, size: 20),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            p.name,
                            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '${CurrencyFormatter.format(p.price)} • ${p.status}',
                            style: const TextStyle(color: AppColors.darkMuted, fontSize: 12),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              );
            },
          ),
        ),
        Container(
          padding: const EdgeInsets.all(16),
          color: AppColors.darkSurface,
          child: SizedBox(
            width: double.infinity,
            child: ElevatedButton(
              onPressed: () => setState(() => _currentStep = 1),
              child: const Text('PROCEED TO INSTRUCTIONS →'),
            ),
          ),
        ),
      ],
    );
  }

  // STEP 2: PROMPT
  Widget _buildStep2Prompt() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            padding: const EdgeInsets.all(16),
            decoration: BoxDecoration(
              color: AppColors.darkSurface,
              borderRadius: BorderRadius.circular(16),
              border: Border.all(color: AppColors.darkBorder),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Row(
                  children: [
                    Icon(Icons.psychology, color: AppColors.primaryBright, size: 22),
                    SizedBox(width: 8),
                    Text(
                      'Bulk Edit Prompt',
                      style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                const Text(
                  'Describe the changes you want to apply across all selected products. Examples:\n• Increase price by 10%\n• Set condition to Certified Refurbished\n• Add 1-year warranty line to description\n• Mark as out of market',
                  style: TextStyle(color: AppColors.darkMuted, fontSize: 13),
                ),
                const SizedBox(height: 16),
                TextField(
                  controller: _instructionsController,
                  maxLines: 5,
                  style: const TextStyle(color: Colors.white, fontSize: 14),
                  decoration: const InputDecoration(
                    labelText: 'Instructions for Gemini',
                    hintText: 'e.g. Decrease price by 5%, change condition to Ex-UK Grade A, and emphasize high-performance SSD in descriptions.',
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 24),
          Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: () => setState(() => _currentStep = 0),
                  child: const Text('← BACK'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: ElevatedButton.icon(
                  onPressed: _startBulkEdit,
                  icon: const Icon(Icons.bolt),
                  label: const Text('PROCESS WITH AI'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  // STEP 3: PROGRESS
  Widget _buildStep3Progress() {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(32),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            if (_errorMessage != null) ...[
              const Icon(Icons.error_outline, size: 64, color: AppColors.danger),
              const SizedBox(height: 16),
              const Text('Bulk Transformation Error', style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold)),
              const SizedBox(height: 8),
              Text(_errorMessage!, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.darkMuted, fontSize: 13)),
              const SizedBox(height: 24),
              ElevatedButton(
                onPressed: _startBulkEdit,
                child: const Text('RETRY'),
              ),
              const SizedBox(height: 12),
              TextButton(
                onPressed: () => setState(() => _currentStep = 1),
                child: const Text('Edit Instructions'),
              ),
            ] else ...[
              const SizedBox(
                width: 72,
                height: 72,
                child: CircularProgressIndicator(
                  strokeWidth: 4,
                  color: AppColors.primaryBright,
                ),
              ),
              const SizedBox(height: 24),
              Text(
                '$_progress%',
                style: const TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.bold),
              ),
              const SizedBox(height: 12),
              Text(
                _statusMessage,
                textAlign: TextAlign.center,
                style: const TextStyle(color: AppColors.primaryBright, fontSize: 15, fontWeight: FontWeight.w600),
              ),
              if (_isGenerating)
                const Padding(
                  padding: EdgeInsets.only(top: 8),
                  child: Text('Live updates connected via Reverb WebSockets', style: TextStyle(color: AppColors.darkMuted, fontSize: 11)),
                ),
            ],
          ],
        ),
      ),
    );
  }

  // STEP 4: DIFF REVIEW
  Widget _buildStep4Diffs() {
    return Column(
      children: [
        Container(
          padding: const EdgeInsets.all(16),
          color: AppColors.darkSurface,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Proposed Modifications (${_diffItems.length})',
                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 15),
              ),
              TextButton(
                onPressed: () {
                  final allApproved = _diffItems.every((d) => d['approved'] == true);
                  setState(() {
                    for (final d in _diffItems) {
                      d['approved'] = !allApproved;
                    }
                  });
                },
                child: const Text('Toggle All'),
              ),
            ],
          ),
        ),
        Expanded(
          child: ListView.builder(
            padding: const EdgeInsets.all(16),
            itemCount: _diffItems.length,
            itemBuilder: (ctx, index) {
              final diff = _diffItems[index];
              final name = diff['name']?.toString() ?? 'Product #${diff['id']}';
              final changes = diff['changes'] is Map ? Map<String, dynamic>.from(diff['changes']) : {};

              return Container(
                margin: const EdgeInsets.only(bottom: 16),
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: AppColors.darkSurface,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                    color: diff['approved'] == true ? AppColors.primary.withAlpha(150) : AppColors.darkBorder,
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Checkbox(
                          value: diff['approved'] == true,
                          activeColor: AppColors.primary,
                          onChanged: (val) {
                            setState(() => diff['approved'] = val ?? false);
                          },
                        ),
                        Expanded(
                          child: Text(
                            name,
                            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 15),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    if (changes.isEmpty)
                      const Text('No changes suggested for this item', style: TextStyle(color: AppColors.darkMuted, fontSize: 12))
                    else
                      ...changes.entries.map((c) {
                        final field = c.key;
                        final oldVal = c.value is Map ? c.value['old'] : null;
                        final newVal = c.value is Map ? c.value['new'] : null;

                        return Padding(
                          padding: const EdgeInsets.symmetric(vertical: 4),
                          child: Row(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Container(
                                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                                decoration: BoxDecoration(
                                  color: AppColors.darkSurfaceMuted,
                                  borderRadius: BorderRadius.circular(4),
                                ),
                                child: Text(field, style: const TextStyle(color: Colors.white70, fontSize: 11, fontWeight: FontWeight.bold)),
                              ),
                              const SizedBox(width: 8),
                              Expanded(
                                child: Text(
                                  '$oldVal → $newVal',
                                  style: const TextStyle(color: AppColors.primaryBright, fontSize: 12),
                                ),
                              ),
                            ],
                          ),
                        );
                      }),
                  ],
                ),
              );
            },
          ),
        ),
        Container(
          padding: const EdgeInsets.all(16),
          color: AppColors.darkSurface,
          child: Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: () => setState(() => _currentStep = 1),
                  child: const Text('← REVISE'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                flex: 2,
                child: ElevatedButton.icon(
                  onPressed: _isCommitting ? null : _commitBulkEdit,
                  icon: _isCommitting
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Icon(Icons.check_circle_outline),
                  label: Text('APPLY (${_diffItems.where((d) => d['approved'] == true).length}) CHANGES'),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
