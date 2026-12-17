<?php
// =====================================================
// الجزء الأول: تعريف الحقول (هذا هو المكان الوحيد الذي نعدّله لإضافة حقل)
// =====================================================

// مصفوفة الحقول: المفتاح = اسم الحقل (يُحفظ في JSON)، والقيمة = مصفوفة فيها عنوان الحقل ونوعه
$fields = [
    // حقل نصي لاسم الطالب
    "name"  => ["label" => "اسم الطالب", "type" => "text"],
    // حقل رقمي للعمر
    "age"   => ["label" => "العمر", "type" => "number"],
    // حقل قائمة منسدلة، وخياراته داخل مصفوفة اسمها options
    "major" => ["label" => "التخصص", "type" => "select", "options" => [
        "هندسة البرمجيات",
        "هندسة تقنية المعلومات",
        "الذكاء الاصطناعي",
        "الأمن السيبراني",
    ]],
    // حقل نصي للمدينة
    "city"  => ["label" => "المدينة", "type" => "text"],
];

// =====================================================
// الجزء الثاني: دالتان مساعدتان (نكتبهما مرة واحدة ونستخدمهما كثيراً)
// =====================================================

// دالة تعرض أي نص بشكل آمن حتى لا يُنفَّذ كود خبيث كتبه المستخدم
function safe($text)
{
    // htmlspecialchars تحوّل الرموز الخاصة مثل < و > إلى نص عادي
    return htmlspecialchars($text, ENT_QUOTES, "UTF-8");
}

// دالة تحفظ المصفوفة في ملف JSON وترجع true عند النجاح أو false عند الفشل
function saveData($file, $data)
{
    // json_encode تحوّل المصفوفة إلى نص JSON (مع دعم العربية وتنسيق مرتب)
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    // نكتب أولاً في ملف مؤقت، وإذا نجح كل شيء ننقله مكان الملف الأصلي، فلا تضيع بياناتنا عند أي خطأ
    return $json !== false
        && file_put_contents($file . ".tmp", $json, LOCK_EX) !== false
        && rename($file . ".tmp", $file);
}

// =====================================================
// الجزء الثالث: قراءة البيانات من الملف
// =====================================================

// اسم ملف تخزين البيانات
$file = "data.json";

// مصفوفة لتجميع رسائل الأخطاء
$errors = [];

// متغير يخبرنا هل الملف سليم ويمكن الحفظ فيه
$canSave = true;

// إذا لم يكن الملف موجوداً ننشئه ونضع فيه مصفوفة فارغة
if (!file_exists($file)) {
    // file_put_contents تكتب نصاً داخل ملف (وتنشئه إذا لم يوجد)
    file_put_contents($file, "[]");
}

// file_get_contents تقرأ محتوى الملف كنص، و json_decode تحوّله إلى مصفوفة (true = مصفوفة وليس كائن)
$data = json_decode(file_get_contents($file), true);

// إذا كان الملف تالفاً (النتيجة ليست مصفوفة) نمنع الحفظ كي لا نمسح بياناتك القديمة
if (!is_array($data)) {
    // نستخدم مصفوفة فارغة للعرض فقط
    $data = [];
    // نوقف الحفظ
    $canSave = false;
    // نضيف رسالة خطأ للمستخدم
    $errors[] = "ملف data.json تالف، لذلك تم إيقاف الحفظ لحماية بياناتك. أصلح الملف أو اجعل محتواه [] .";
}

// مصفوفة لتذكّر ما كتبه المستخدم إذا حدث خطأ (حتى لا يعيد كتابته)
$old = [];

// =====================================================
// الجزء الرابع: استقبال بيانات النموذج (POST)
// =====================================================

// نتحقق أن الصفحة وصلتها بيانات بطريقة POST وأن الملف سليم
if ($_SERVER["REQUEST_METHOD"] == "POST" && $canSave) {

    // إذا وصل حقل delete_index فهذا يعني أن المستخدم ضغط زر الحذف
    if (isset($_POST["delete_index"])) {

        // تحويل رقم السجل إلى عدد صحيح
        $index = (int) $_POST["delete_index"];

        // التأكد أن السجل موجود فعلاً
        if (isset($data[$index])) {
            // حذف السجل من المصفوفة
            unset($data[$index]);
            // إعادة ترقيم المصفوفة من الصفر بعد الحذف
            $data = array_values($data);
            // حفظ البيانات، ثم إعادة التوجيه لمنع تكرار الحذف عند تحديث الصفحة
            if (saveData($file, $data)) {
                header("Location: index.php?msg=deleted");
                exit;
            }
            // إذا فشل الحفظ نعرض خطأ
            $errors[] = "تعذر حفظ الملف، حاول مرة أخرى.";
        }

    } else {

        // مصفوفة السجل الجديد (فارغة في البداية)
        $newRecord = [];

        // حلقة foreach تمرّ على كل حقل في مصفوفة الحقول وتتحقق من قيمته
        foreach ($fields as $key => $field) {

            // قراءة القيمة المرسلة من النموذج، وإذا لم توجد نستخدم نصاً فارغاً، و trim تحذف المسافات الزائدة
            $value = trim($_POST[$key] ?? "");

            // حفظ القيمة لإعادة عرضها في النموذج إذا وُجد خطأ
            $old[$key] = $value;

            // الحالة الأولى: الحقل فارغ
            if ($value === "") {
                $errors[] = "حقل «" . $field["label"] . "» مطلوب.";

            // الحالة الثانية: حقل رقمي لكن القيمة ليست رقماً صحيحاً موجباً
            } elseif ($field["type"] == "number" && (!is_numeric($value) || $value < 0)) {
                $errors[] = "حقل «" . $field["label"] . "» يجب أن يكون رقماً موجباً.";

            // الحالة الثالثة: قائمة منسدلة لكن القيمة ليست من الخيارات المسموحة
            } elseif ($field["type"] == "select" && !in_array($value, $field["options"])) {
                $errors[] = "اختر قيمة صحيحة في حقل «" . $field["label"] . "».";
            }

            // إضافة القيمة إلى السجل الجديد باسم الحقل
            $newRecord[$key] = $value;
        }

        // إذا لم توجد أخطاء نضيف السجل ونحفظ
        if (count($errors) == 0) {
            // إضافة السجل في نهاية المصفوفة
            $data[] = $newRecord;
            // حفظ ثم إعادة التوجيه (نمط PRG) حتى لا يتكرر الإرسال عند تحديث الصفحة
            if (saveData($file, $data)) {
                header("Location: index.php?msg=added");
                exit;
            }
            // إذا فشل الحفظ نعرض خطأ
            $errors[] = "تعذر حفظ الملف، حاول مرة أخرى.";
        }
    }
}

// =====================================================
// الجزء الخامس: رسائل النجاح
// =====================================================

// مصفوفة الرسائل الجاهزة: المفتاح هو قيمة msg في الرابط
$messages = [
    "added"   => "تمت إضافة السجل بنجاح ✅",
    "deleted" => "تم حذف السجل بنجاح 🗑️",
];

// قراءة قيمة msg من الرابط (GET) وإذا لم توجد نستخدم نصاً فارغاً
$msg = $_GET["msg"] ?? "";
?>
<!DOCTYPE html>
<!-- lang="ar" و dir="rtl" تجعلان الصفحة عربية وتكتب من اليمين إلى اليسار -->
<html lang="ar" dir="rtl">
<head>
    <!-- ترميز UTF-8 لعرض الحروف العربية بشكل صحيح -->
    <meta charset="UTF-8">
    <!-- يجعل الصفحة متجاوبة مع شاشة الجوال -->
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- عنوان الصفحة في المتصفح -->
    <title>Mini Form &amp; Data Builder</title>
    <!-- ربط ملف التنسيق -->
    <link rel="stylesheet" href="style.css">
</head>
<body>
<!-- الحاوية الرئيسية للصفحة -->
<div class="container">

    <!-- ترويسة الصفحة -->
    <header class="header">
        <h1>Mini Form &amp; Data Builder</h1>
        <p>أنشئ النموذج من مصفوفة واحدة، واحفظ البيانات في ملف JSON</p>
    </header>

    <!-- إذا كانت الرسالة موجودة في مصفوفة الرسائل نعرضها (صيغة if: ... endif; مناسبة لملفات HTML) -->
    <?php if (isset($messages[$msg])): ?>
        <div class="alert success"><?= safe($messages[$msg]) ?></div>
    <?php endif; ?>

    <!-- إذا وُجدت أخطاء نعرضها كلها بحلقة foreach -->
    <?php foreach ($errors as $error): ?>
        <div class="alert error"><?= safe($error) ?></div>
    <?php endforeach; ?>

    <!-- صف علوي: بطاقة الإحصائية + بطاقة النموذج -->
    <div class="top-row">

        <!-- بطاقة عدد السجلات؛ count() تحسب عدد عناصر المصفوفة -->
        <div class="card stat-card">
            <span>إجمالي السجلات</span>
            <strong><?= count($data) ?></strong>
        </div>

        <!-- بطاقة النموذج: method="post" تعني إرسال البيانات بطريقة POST -->
        <div class="card form-card">
            <h2>إضافة سجل جديد</h2>
            <form method="post">
                <div class="fields">

                    <!-- حلقة تولّد حقلاً لكل عنصر في مصفوفة الحقول تلقائياً -->
                    <?php foreach ($fields as $key => $field): ?>
                        <div class="field">
                            <!-- عنوان الحقل -->
                            <label for="<?= $key ?>"><?= safe($field["label"]) ?></label>

                            <!-- إذا كان النوع select نرسم قائمة منسدلة -->
                            <?php if ($field["type"] == "select"): ?>
                                <select id="<?= $key ?>" name="<?= $key ?>" required>
                                    <option value="">-- اختر --</option>
                                    <!-- حلقة تولّد الخيارات من مصفوفة options -->
                                    <?php foreach ($field["options"] as $option): ?>
                                        <!-- إذا كان الخيار هو ما اختاره المستخدم سابقاً نضع selected -->
                                        <option value="<?= safe($option) ?>" <?= (($old[$key] ?? "") == $option) ? "selected" : "" ?>>
                                            <?= safe($option) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>

                            <!-- غير ذلك: حقل input بنوع text أو number حسب المصفوفة -->
                            <?php else: ?>
                                <input id="<?= $key ?>" name="<?= $key ?>" type="<?= $field["type"] ?>"
                                       value="<?= safe($old[$key] ?? "") ?>" required>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                </div>
                <!-- زر الإرسال -->
                <button type="submit" class="btn">إضافة السجل</button>
            </form>
        </div>
    </div>

    <!-- بطاقة الجدول والبحث -->
    <div class="card">
        <h2>السجلات المحفوظة</h2>

        <!-- حقل البحث الفوري (يعمل بالجافاسكربت أثناء الكتابة) -->
        <input type="search" id="searchBox" class="search" placeholder="🔍 ابحث في السجلات...">

        <!-- إذا لا توجد سجلات نعرض رسالة ودّية بدل الجدول -->
        <?php if (count($data) == 0): ?>
            <div class="empty">📭 لا توجد سجلات بعد. أضف أول سجل من النموذج أعلاه.</div>
        <?php else: ?>
            <!-- غلاف يسمح بالتمرير الأفقي للجدول على الجوال -->
            <div class="table-wrap">
                <table id="dataTable">
                    <thead>
                        <tr>
                            <!-- رؤوس الأعمدة تُولَّد من مصفوفة الحقول -->
                            <?php foreach ($fields as $field): ?>
                                <th><?= safe($field["label"]) ?></th>
                            <?php endforeach; ?>
                            <th>الإجراء</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- حلقة على كل سجل محفوظ؛ $index هو رقمه في المصفوفة -->
                        <?php foreach ($data as $index => $record): ?>
                            <!-- data-search يحمل نص السجل كاملاً ليستخدمه البحث؛ implode تجمع القيم في نص واحد -->
                            <tr data-search="<?= safe(implode(" ", $record)) ?>">
                                <!-- عمود لكل حقل؛ إذا لم يكن الحقل موجوداً في سجل قديم نعرض "-" -->
                                <?php foreach ($fields as $key => $field): ?>
                                    <td><?= safe($record[$key] ?? "-") ?></td>
                                <?php endforeach; ?>
                                <td>
                                    <!-- نموذج الحذف؛ confirm() تسأل المستخدم قبل الإرسال -->
                                    <form method="post" onsubmit="return confirm('هل أنت متأكد من حذف هذا السجل؟');">
                                        <!-- حقل مخفي يحمل رقم السجل المراد حذفه -->
                                        <input type="hidden" name="delete_index" value="<?= $index ?>">
                                        <button type="submit" class="btn btn-danger">حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <!-- رسالة تظهر عندما لا يطابق البحث أي سجل (مخفية افتراضياً) -->
            <div class="empty" id="noResult" hidden>لا توجد نتائج مطابقة للبحث.</div>
        <?php endif; ?>
    </div>
</div>

<script>
    // الحصول على حقل البحث من الصفحة عن طريق الـ id
    const searchBox = document.getElementById("searchBox");
    // الحصول على كل صفوف الجدول (تكون فارغة إذا لا توجد سجلات)
    const rows = document.querySelectorAll("#dataTable tbody tr");
    // الحصول على رسالة "لا توجد نتائج"
    const noResult = document.getElementById("noResult");

    // تنفيذ الدالة كلما كتب المستخدم أو مسح حرفاً في حقل البحث
    searchBox.addEventListener("input", function () {
        // النص المكتوب بحروف صغيرة لتجاهل الفرق بين الكبيرة والصغيرة
        const text = searchBox.value.toLowerCase();
        // عدّاد للصفوف الظاهرة
        let visibleCount = 0;
        // المرور على كل صف
        rows.forEach(function (row) {
            // هل نص الصف يحتوي على الكلمة المكتوبة؟
            const found = row.dataset.search.toLowerCase().includes(text);
            // إظهار الصف إذا وُجد، وإخفاؤه إذا لم يوجد
            row.style.display = found ? "" : "none";
            // زيادة العدّاد عند ظهور صف
            if (found) visibleCount++;
        });
        // إظهار رسالة "لا نتائج" فقط إذا توجد سجلات ولم يظهر أي منها
        if (noResult) noResult.hidden = !(rows.length > 0 && visibleCount === 0);
    });
</script>
</body>
</html>
