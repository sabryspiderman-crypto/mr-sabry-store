/*
============================================================
1. هيكل قاعدة البيانات (Database Migrations)
============================================================
قم بتنفيذ هذه الأوامر في Terminal لإنشاء الجداول:
php artisan make:migration create_education_store_tables
*/

Schema::create('programs', function (Blueprint $table) {
    $table->id();
    $table->string('stage'); // المرحلة
    $table->string('grade'); // الصف
    $table->string('subject'); // المادة
    $table->string('title'); // اسم البرنامج
    $table->decimal('price', 8, 2); // السعر
    $table->text('demo_url'); // رابط التجربة
    $table->text('full_url'); // رابط النسخة الكاملة
    $table->timestamps();
});

Schema::create('activation_codes', function (Blueprint $table) {
    $table->id();
    $table->foreignId('program_id')->constrained();
    $table->string('code')->unique(); // كود التفعيل اليدوي
    $table->boolean('is_used')->default(false);
    $table->foreignId('user_id')->nullable();
    $table->timestamps();
});

Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id');
    $table->foreignId('program_id');
    $table->string('sender_phone'); // رقم الطالب المحول منه
    $table->decimal('amount', 8, 2);
    $table->enum('status', ['pending', 'completed'])->default('pending');
    $table->timestamps();
});

/*
============================================================
2. محرك التفعيل التلقائي (Backend Controller)
============================================================
هذا الكود يربط بين رسالة فودافون كاش وتسليم الكود للطالب
*/

namespace App\Http\Controllers;
use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\ActivationCode;

class StoreController extends Controller {
    
    // رقم محفظتك المعتمد
    private $my_wallet = "01009742094";

    // تفعيل الكود تلقائياً عند وصول رسالة SMS من تطبيق Forwarder
    public function vfcashWebhook(Request $request) {
        $msg = $request->input('message'); // نص الرسالة
        $from = $request->input('phone'); // رقم الطالب

        // تحليل رسالة فودافون كاش: "تم استلام مبلغ 50 ج.م من رقم 010..."
        if (str_contains($msg, 'تم استلام مبلغ')) {
            preg_match('/مبلغ (\d+)/', $msg, $amount);
            
            // البحث عن طلب معلق يطابق البيانات
            $order = Order::where('sender_phone', $from)
                          ->where('amount', $amount[1])
                          ->where('status', 'pending')
                          ->first();

            if ($order) {
                // سحب أول كود متاح للبرنامج
                $availableCode = ActivationCode::where('program_id', $order->program_id)
                                               ->where('is_used', false)
                                               ->first();

                if ($availableCode) {
                    $availableCode->update(['is_used' => true, 'user_id' => $order->user_id]);
                    $order->update(['status' => 'completed']);
                    return response()->json(['status' => 'success', 'code' => $availableCode->code]);
                }
            }
        }
    }
}

/*
============================================================
3. واجهة المستخدم (Frontend UI - React Component)
============================================================
واجهة الدفع التي تظهر للطالب وتوضح الرقم 01009742094
*/

import React, { useState } from 'react';

const PaymentPage = ({ program }) => {
  const walletNumber = "01009742094";

  return (
    <div className="max-w-md mx-auto mt-10 p-6 bg-white shadow-2xl rounded-2xl text-right" dir="rtl">
      <h1 className="text-2xl font-bold text-blue-600 mb-4 font-sans">تفعيل البرنامج</h1>
      <div className="bg-gray-100 p-4 rounded-lg mb-6">
        <p className="text-lg">برنامج: <span className="font-bold">{program.title}</span></p>
        <p className="text-lg">السعر المطلوب: <span className="text-green-600 font-bold">{program.price} ج.م</span></p>
      </div>

      <div className="border-2 border-dashed border-blue-400 p-4 rounded-xl mb-6">
        <p className="text-sm text-gray-600">حول المبلغ الآن إلى محفظة فودافون كاش:</p>
        <p className="text-3xl font-mono font-bold text-center my-2 text-blue-800">{walletNumber}</p>
        <button 
          onClick={() => navigator.clipboard.writeText(walletNumber)}
          className="w-full bg-blue-100 text-blue-700 py-1 rounded text-sm hover:bg-blue-200"
        >
          نسخ الرقم
        </button>
      </div>

      <div className="space-y-4">
        <div>
          <label className="block text-sm font-bold mb-1">رقم الموبايل الذي حولت منه:</label>
          <input 
            type="text" 
            placeholder="01xxxxxxxxx" 
            className="w-full border p-3 rounded-lg focus:ring-2 focus:ring-blue-500 outline-none"
          />
        </div>
        <button className="w-full bg-green-500 text-white font-bold py-3 rounded-xl hover:bg-green-600 transition">
          تحقق من الدفع واستلم الكود
        </button>
      </div>
      
      <p className="text-xs text-gray-400 mt-4 text-center">
        سيتم تفعيل الكود تلقائياً بمجرد تأكيد التحويل
      </p>
    </div>
  );
};

export default PaymentPage;
