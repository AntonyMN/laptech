import 'dart:io';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import '../../core/api/api_client.dart';
import '../../core/models/category_model.dart';
import '../../core/services/ai_task_service.dart';
import '../../core/theme/app_colors.dart';
import 'products_controller.dart';

class AiAddProductDialog extends ConsumerStatefulWidget {
  const AiAddProductDialog({super.key});

  @override
  ConsumerState<AiAddProductDialog> createState() => _AiAddProductDialogState();
}

class _AiAddProductDialogState extends ConsumerState<AiAddProductDialog> {
  int _currentStep = 0; // 0: Images, 1: Notes, 2: Generating, 3: Review

  // Step 1: Images
  final List<File> _selectedImages = [];
  final List<bool> _modifyFlags = [];

  // Step 2: Notes
  final _notesController = TextEditingController();
  int? _fallbackCategoryId;

  // Step 3: Generation Progress
  bool _isGenerating = false;
  int _progress = 0;
  String _statusMessage = 'Initializing AI pipeline...';
  String? _taskId;
  String? _errorMessage;

  // Step 4: Generated Products Review
  List<Map<String, dynamic>> _reviewedProducts = [];
  bool _isCommitting = false;

  @override
  void dispose() {
    _notesController.dispose();
    super.dispose();
  }

  Future<void> _pickImages() async {
    try {
      final picker = ImagePicker();
      final images = await picker.pickMultiImage(maxWidth: 1200, imageQuality: 85);
      if (images.isNotEmpty) {
        setState(() {
          for (final img in images) {
            _selectedImages.add(File(img.path));
            _modifyFlags.add(false); // default to keep original unless toggled
          }
        });
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Failed to pick images: $e')),
        );
      }
    }
  }

  void _removeImage(int index) {
    setState(() {
      _selectedImages.removeAt(index);
      _modifyFlags.removeAt(index);
    });
  }

  Future<void> _startGeneration() async {
    if (_selectedImages.isEmpty && _notesController.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Please upload at least one image or enter product notes.')),
      );
      return;
    }

    setState(() {
      _currentStep = 2;
      _isGenerating = true;
      _progress = 10;
      _statusMessage = 'Uploading imagery and prompt to Gemini...';
      _errorMessage = null;
    });

    try {
      final repo = ref.read(productsRepositoryProvider);
      final taskId = await repo.generateAiBatch(
        prompt: _notesController.text.trim(),
        imageFiles: _selectedImages,
        modifyFlags: _modifyFlags,
        fallbackCategoryId: _fallbackCategoryId,
      );

      _taskId = taskId;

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

      final products = (result['products'] as List? ?? []).map((item) {
        final map = Map<String, dynamic>.from(item as Map);
        map['approved'] = true;
        return map;
      }).toList();

      if (mounted) {
        setState(() {
          _reviewedProducts = products;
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

  Future<void> _commitApproved() async {
    final approvedList = _reviewedProducts.where((p) => p['approved'] == true).toList();
    if (approvedList.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('No products selected for import.')),
      );
      return;
    }

    setState(() => _isCommitting = true);

    try {
      final repo = ref.read(productsRepositoryProvider);
      final res = await repo.commitAiBatch(approvedList);

      await ref.read(productsControllerProvider.notifier).fetchProducts();

      if (mounted) {
        Navigator.of(context).pop();
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            backgroundColor: AppColors.success,
            content: Text(res['message']?.toString() ?? 'Products imported successfully!'),
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(backgroundColor: AppColors.danger, content: Text('Import failed: $e')),
        );
      }
    } finally {
      if (mounted) setState(() => _isCommitting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final categories = ref.watch(productsControllerProvider).categories;

    return Dialog.fullscreen(
      child: Scaffold(
        backgroundColor: AppColors.darkPage,
        appBar: AppBar(
          title: const Row(
            children: [
              Icon(Icons.auto_awesome, color: AppColors.primaryBright, size: 20),
              SizedBox(width: 8),
              Text('Add with AI Wizard'),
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
                  _stepIndicator(0, '1. Images'),
                  _stepIndicator(1, '2. Notes'),
                  _stepIndicator(2, '3. AI Run'),
                  _stepIndicator(3, '4. Review'),
                ],
              ),
            ),
          ),
        ),
        body: _buildStepContent(categories),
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

  Widget _buildStepContent(List<CategoryModel> categories) {
    switch (_currentStep) {
      case 0:
        return _buildStep1Images();
      case 1:
        return _buildStep2Notes(categories);
      case 2:
        return _buildStep3Progress();
      case 3:
        return _buildStep4Review(categories);
      default:
        return const SizedBox();
    }
  }

  // STEP 1: IMAGES
  Widget _buildStep1Images() {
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
                    Icon(Icons.photo_library, color: AppColors.primaryBright, size: 20),
                    SizedBox(width: 8),
                    Text(
                      'Upload Product Imagery',
                      style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                const Text(
                  'Upload raw product photos. For each photo, choose whether Gemini should enhance/render a studio background or preserve it as is.',
                  style: TextStyle(color: AppColors.darkMuted, fontSize: 13),
                ),
                const SizedBox(height: 16),
                ElevatedButton.icon(
                  onPressed: _pickImages,
                  icon: const Icon(Icons.add_photo_alternate),
                  label: const Text('SELECT IMAGES FROM DEVICE'),
                ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          if (_selectedImages.isEmpty)
            Container(
              padding: const EdgeInsets.symmetric(vertical: 40),
              alignment: Alignment.center,
              child: const Column(
                children: [
                  Icon(Icons.cloud_upload_outlined, size: 48, color: AppColors.darkMuted),
                  SizedBox(height: 12),
                  Text('No images selected yet', style: TextStyle(color: Colors.white70)),
                  SizedBox(height: 4),
                  Text('You can also proceed with text description only', style: TextStyle(color: AppColors.darkMuted, fontSize: 12)),
                ],
              ),
            )
          else ...[
            Text(
              'Selected Images (${_selectedImages.length})',
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
            ),
            const SizedBox(height: 12),
            ...List.generate(_selectedImages.length, (index) {
              final file = _selectedImages[index];
              return Container(
                margin: const EdgeInsets.only(bottom: 12),
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: AppColors.darkSurface,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: AppColors.darkBorder),
                ),
                child: Row(
                  children: [
                    ClipRRect(
                      borderRadius: BorderRadius.circular(8),
                      child: Image.file(file, width: 70, height: 70, fit: BoxFit.cover),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            file.path.split('/').last,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w600),
                          ),
                          const SizedBox(height: 6),
                          Row(
                            children: [
                              Checkbox(
                                value: _modifyFlags[index],
                                activeColor: AppColors.primary,
                                onChanged: (val) {
                                  setState(() => _modifyFlags[index] = val ?? false);
                                },
                              ),
                              const Expanded(
                                child: Text(
                                  'Enhance studio background with AI',
                                  style: TextStyle(color: AppColors.darkMuted, fontSize: 12),
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.delete_outline, color: AppColors.danger),
                      onPressed: () => _removeImage(index),
                    ),
                  ],
                ),
              );
            }),
          ],
          const SizedBox(height: 24),
          ElevatedButton(
            onPressed: () => setState(() => _currentStep = 1),
            child: const Text('NEXT: MINIMAL DETAILS & NOTES →'),
          ),
        ],
      ),
    );
  }

  // STEP 2: NOTES
  Widget _buildStep2Notes(List<CategoryModel> categories) {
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
                    Icon(Icons.edit_note, color: AppColors.primaryBright, size: 20),
                    SizedBox(width: 8),
                    Text(
                      'Minimal Details & Instructions',
                      style: TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 16),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                const Text(
                  'Provide quick rough notes, specs, or invoice text. Gemini will structure titles, conditions, pricing, and hardware specs.',
                  style: TextStyle(color: AppColors.darkMuted, fontSize: 13),
                ),
                const SizedBox(height: 16),
                TextField(
                  controller: _notesController,
                  maxLines: 6,
                  style: const TextStyle(color: Colors.white, fontSize: 14),
                  decoration: const InputDecoration(
                    labelText: 'Product Notes / Specs / Manifest',
                    hintText: 'e.g. 3 Laptops:\n1. Dell Latitude 5420 i7 11th Gen 16GB 512GB SSD Grade A Ex-UK KES 48,000\n2. HP EliteBook 840 G8 i5 16GB 256GB KES 42,000...',
                  ),
                ),
                const SizedBox(height: 16),
                DropdownButtonFormField<int>(
                  initialValue: _fallbackCategoryId,
                  dropdownColor: AppColors.darkSurface,
                  style: const TextStyle(color: Colors.white),
                  decoration: const InputDecoration(
                    labelText: 'Fallback Category',
                    hintText: 'Select default category if unspecified',
                  ),
                  items: categories
                      .map((cat) => DropdownMenuItem(
                            value: cat.id,
                            child: Text(cat.name, style: const TextStyle(color: Colors.white)),
                          ))
                      .toList(),
                  onChanged: (val) => setState(() => _fallbackCategoryId = val),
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
                  onPressed: _startGeneration,
                  icon: const Icon(Icons.bolt),
                  label: const Text('GENERATE WITH GEMINI'),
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
              const Text('Generation Encountered an Error', style: TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.bold)),
              const SizedBox(height: 8),
              Text(_errorMessage!, textAlign: TextAlign.center, style: const TextStyle(color: AppColors.darkMuted, fontSize: 13)),
              const SizedBox(height: 24),
              ElevatedButton(
                onPressed: _startGeneration,
                child: const Text('TRY AGAIN'),
              ),
              const SizedBox(height: 12),
              TextButton(
                onPressed: () => setState(() => _currentStep = 1),
                child: const Text('Back to Notes'),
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
              const SizedBox(height: 16),
              const Text(
                'Processing via Laravel queue & Reverb WebSockets. Multimodal model is identifying specifications, prices, and optimizing imagery in the background.',
                textAlign: TextAlign.center,
                style: TextStyle(color: AppColors.darkMuted, fontSize: 12),
              ),
              if (_isGenerating && _taskId != null) ...[
                const SizedBox(height: 8),
                Text('Task: $_taskId', style: const TextStyle(color: AppColors.darkMuted, fontSize: 11)),
              ],
            ],
          ],
        ),
      ),
    );
  }

  // STEP 4: REVIEW
  Widget _buildStep4Review(List<CategoryModel> categories) {
    final baseUrl = ApiClient.instance.baseUrl;

    return Column(
      children: [
        Container(
          padding: const EdgeInsets.all(16),
          color: AppColors.darkSurface,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.spaceBetween,
            children: [
              Text(
                'Generated Products (${_reviewedProducts.length})',
                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 15),
              ),
              TextButton(
                onPressed: () {
                  final allApproved = _reviewedProducts.every((p) => p['approved'] == true);
                  setState(() {
                    for (final p in _reviewedProducts) {
                      p['approved'] = !allApproved;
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
            itemCount: _reviewedProducts.length,
            itemBuilder: (ctx, index) {
              final item = _reviewedProducts[index];
              final rawImage = item['image']?.toString();
              String? fullImageUrl;
              if (rawImage != null && rawImage.isNotEmpty) {
                if (rawImage.startsWith('http://') || rawImage.startsWith('https://')) {
                  fullImageUrl = rawImage;
                } else {
                  fullImageUrl = '$baseUrl$rawImage'.replaceAll('/api/', '/');
                }
              }

              return Container(
                margin: const EdgeInsets.only(bottom: 16),
                padding: const EdgeInsets.all(16),
                decoration: BoxDecoration(
                  color: AppColors.darkSurface,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                    color: item['approved'] == true ? AppColors.primary.withAlpha(150) : AppColors.darkBorder,
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Checkbox(
                          value: item['approved'] == true,
                          activeColor: AppColors.primary,
                          onChanged: (val) {
                            setState(() => item['approved'] = val ?? false);
                          },
                        ),
                        if (fullImageUrl != null)
                          ClipRRect(
                            borderRadius: BorderRadius.circular(8),
                            child: CachedNetworkImage(
                              imageUrl: fullImageUrl,
                              width: 60,
                              height: 60,
                              fit: BoxFit.cover,
                              errorWidget: (_, __, ___) => const Icon(Icons.image_not_supported, color: AppColors.darkMuted),
                            ),
                          ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              TextFormField(
                                initialValue: item['name']?.toString() ?? '',
                                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold, fontSize: 14),
                                decoration: const InputDecoration(isDense: true, labelText: 'Product Name'),
                                onChanged: (val) => item['name'] = val,
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    Row(
                      children: [
                        Expanded(
                          flex: 2,
                          child: TextFormField(
                            initialValue: item['price']?.toString() ?? '0',
                            keyboardType: TextInputType.number,
                            style: const TextStyle(color: Colors.white),
                            decoration: const InputDecoration(isDense: true, labelText: 'Price (KES)'),
                            onChanged: (val) => item['price'] = double.tryParse(val) ?? 0,
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          flex: 3,
                          child: DropdownButtonFormField<int>(
                            initialValue: item['category_id'] is int ? item['category_id'] : int.tryParse(item['category_id']?.toString() ?? '0'),
                            dropdownColor: AppColors.darkSurface,
                            style: const TextStyle(color: Colors.white, fontSize: 13),
                            decoration: const InputDecoration(isDense: true, labelText: 'Category'),
                            items: categories
                                .map((c) => DropdownMenuItem(value: c.id, child: Text(c.name)))
                                .toList(),
                            onChanged: (val) => item['category_id'] = val,
                          ),
                        ),
                      ],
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
          child: Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: () => setState(() => _currentStep = 1),
                  child: const Text('← RE-RUN'),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                flex: 2,
                child: ElevatedButton.icon(
                  onPressed: _isCommitting ? null : _commitApproved,
                  icon: _isCommitting
                      ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                      : const Icon(Icons.check_circle_outline),
                  label: Text('IMPORT APPROVED (${_reviewedProducts.where((p) => p['approved'] == true).length})'),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }
}
