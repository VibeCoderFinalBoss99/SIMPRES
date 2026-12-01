package com.simpres.app.ui.auth

import android.animation.Animator
import android.animation.AnimatorListenerAdapter
import android.animation.ValueAnimator
import android.content.res.ColorStateList
import android.text.method.HideReturnsTransformationMethod
import android.view.LayoutInflater
import android.view.ViewGroup
import android.widget.Button
import android.widget.TextView
import androidx.annotation.RawRes
import androidx.annotation.StringRes
import androidx.core.content.ContextCompat
import androidx.core.os.bundleOf
import androidx.recyclerview.widget.RecyclerView
import androidx.viewpager2.widget.ViewPager2
import com.airbnb.lottie.LottieAnimationView
import com.simpres.app.data.ApiResult
import com.simpres.app.data.Session
import com.simpres.app.data.call
import android.text.method.PasswordTransformationMethod
import android.view.View
import android.widget.EditText
import android.widget.ImageView
import com.simpres.app.R
import com.simpres.app.ui.BaseFragment
import com.simpres.app.ui.onClick

/** Short pause after the intro animation so the app name can be read. */
private const val SPLASH_HOLD_MS = 600L
/** Used when system animations are off: no intro, just a brief splash. */
private const val SPLASH_NO_ANIM_MS = 900L

class SplashFragment : BaseFragment(R.layout.fragment_splash) {
    override fun onReady(view: View) {
        val intro = view.findViewById<LottieAnimationView>(R.id.lottieIntro)
        val texts = listOf(R.id.tvAppName, R.id.vGoldBar, R.id.tvTagline).map { view.findViewById<View>(it) }

        if (!ValueAnimator.areAnimatorsEnabled()) {
            intro.progress = 1f
            view.postDelayed({ goNext() }, SPLASH_NO_ANIM_MS)
            return
        }

        // App name and tagline fade up while the logo animation finishes.
        texts.forEachIndexed { i, text ->
            text.alpha = 0f
            text.translationY = 16 * resources.displayMetrics.density
            text.animate().alpha(1f).translationY(0f)
                .setStartDelay(900L + i * 120L).setDuration(450L).start()
        }
        intro.addAnimatorListener(object : AnimatorListenerAdapter() {
            override fun onAnimationEnd(animation: Animator) {
                view.postDelayed({ goNext() }, SPLASH_HOLD_MS)
            }
        })
        intro.playAnimation()
    }

    private fun goNext() {
        if (!isAdded) return
        // Already signed in: straight to Beranda. Otherwise onboarding, then login.
        if (Session.isLoggedIn) reset(R.id.homeFragment, R.id.splashFragment) else replace(R.id.onboardingFragment)
    }

    override fun onStart() {
        super.onStart()
        setStatusBar(R.color.primary, lightIcons = false)
    }

    override fun onStop() {
        super.onStop()
        setStatusBar(R.color.bg, lightIcons = !isNight())
    }
}

private class OnboardingPage(@RawRes val animation: Int, @StringRes val title: Int, @StringRes val desc: Int)

private val onboardingPages = listOf(
    OnboardingPage(R.raw.onboarding_location, R.string.onboarding_absen_cukup_dari_hp, R.string.onboarding_lokasimu_dicek_otomatis_dengan),
    OnboardingPage(R.raw.onboarding_offline, R.string.onboarding_offline_title, R.string.onboarding_offline_desc),
    OnboardingPage(R.raw.onboarding_leave, R.string.onboarding_leave_title, R.string.onboarding_leave_desc),
)

class OnboardingFragment : BaseFragment(R.layout.fragment_onboarding) {
    override fun onReady(view: View) {
        val pager = view.findViewById<ViewPager2>(R.id.pager)
        val dots = view.findViewById<ViewGroup>(R.id.dots)
        val step = view.findViewById<TextView>(R.id.tvStep)
        val next = view.findViewById<Button>(R.id.btnNext)
        val last = onboardingPages.lastIndex

        pager.adapter = OnboardingAdapter()
        pager.registerOnPageChangeCallback(object : ViewPager2.OnPageChangeCallback() {
            override fun onPageSelected(position: Int) {
                step.text = getString(R.string.onboarding_step, position + 1, onboardingPages.size)
                next.setText(if (position == last) R.string.onboarding_mulai else R.string.onboarding_lanjut)
                updateDots(dots, position)
            }
        })

        view.onClick(R.id.btnSkip) { replace(R.id.loginFragment) }
        next.setOnClickListener {
            if (pager.currentItem == last) replace(R.id.loginFragment) else pager.currentItem += 1
        }
    }

    /** Active dot stretches into a bar; the change is animated by resizing the views. */
    private fun updateDots(dots: ViewGroup, active: Int) {
        val density = resources.displayMetrics.density
        for (i in 0 until dots.childCount) {
            val dot = dots.getChildAt(i)
            val target = ((if (i == active) 24 else 6) * density).toInt()
            ValueAnimator.ofInt(dot.width.takeIf { it > 0 } ?: target, target).apply {
                duration = 220L
                addUpdateListener {
                    dot.layoutParams = dot.layoutParams.apply { width = it.animatedValue as Int }
                }
                start()
            }
            dot.backgroundTintList = ColorStateList.valueOf(
                ContextCompat.getColor(requireContext(), if (i == active) R.color.primary else R.color.dot_off)
            )
        }
    }

    private class OnboardingAdapter : RecyclerView.Adapter<OnboardingAdapter.Holder>() {
        class Holder(view: View) : RecyclerView.ViewHolder(view) {
            val lottie: LottieAnimationView = view.findViewById(R.id.lottie)
            val title: TextView = view.findViewById(R.id.tvTitle)
            val desc: TextView = view.findViewById(R.id.tvDesc)
        }

        override fun onCreateViewHolder(parent: ViewGroup, viewType: Int) =
            Holder(LayoutInflater.from(parent.context).inflate(R.layout.item_onboarding, parent, false))

        override fun getItemCount() = onboardingPages.size

        override fun onBindViewHolder(holder: Holder, position: Int) {
            val page = onboardingPages[position]
            holder.lottie.setAnimation(page.animation)
            holder.title.setText(page.title)
            holder.desc.setText(page.desc)
        }

        // Only the visible page plays, so off-screen animations do not use the CPU.
        override fun onViewAttachedToWindow(holder: Holder) {
            if (ValueAnimator.areAnimatorsEnabled()) holder.lottie.playAnimation()
        }

        override fun onViewDetachedFromWindow(holder: Holder) = holder.lottie.pauseAnimation()
    }
}

class LoginFragment : BaseFragment(R.layout.fragment_login) {
    override fun onReady(view: View) {
        val username = view.findViewById<EditText>(R.id.etUsername)
        val password = view.findViewById<EditText>(R.id.etPassword)

        // Ikon mata: sandi tersembunyi = mata biasa (ketuk untuk melihat), sandi terlihat = mata dicoret (ketuk untuk sembunyikan).
        val toggle = view.findViewById<ImageView>(R.id.btnTogglePassword)
        view.onClick(R.id.btnTogglePassword) {
            val hidden = password.transformationMethod is PasswordTransformationMethod
            password.transformationMethod =
                if (hidden) HideReturnsTransformationMethod.getInstance() else PasswordTransformationMethod.getInstance()
            password.setSelection(password.text.length)
            toggle.setImageResource(if (hidden) R.drawable.ic_eye_off else R.drawable.ic_eye)
            toggle.contentDescription = getString(if (hidden) R.string.login_sembunyikan_kata_sandi else R.string.login_tampilkan_kata_sandi)
        }
        // Sample text from the design is cleared so the real account can be typed.
        username.setText("")
        password.setText("")
        username.hint = getString(R.string.login_email_hint)

        view.onClick(R.id.tvForgot) { go(R.id.forgotFragment) }
        val button = view.findViewById<Button>(R.id.btnLogin)
        button.setOnClickListener {
            val email = username.text.toString().trim()
            val pass = password.text.toString()
            if (email.isEmpty() || pass.isEmpty()) {
                toast(R.string.msg_fill_credentials)
                return@setOnClickListener
            }
            button.isEnabled = false
            button.setText(R.string.login_loading)
            launch {
                when (val r = call { login(mapOf("email" to email, "password" to pass)) }) {
                    is ApiResult.Ok -> {
                        Session.save(r.value.token, r.value.user)
                        com.simpres.app.data.Background.schedule(requireContext())
                        com.simpres.app.data.Push.register(requireContext())
                        if (r.value.user.role == "admin") toast(getString(R.string.login_admin_note))
                        reset(R.id.homeFragment, R.id.loginFragment)
                        return@launch
                    }
                    is ApiResult.Failed -> alert(r.message)
                    ApiResult.Offline -> alert(getString(R.string.msg_server_unreachable))
                }
                button.isEnabled = true
                button.setText(R.string.login_masuk)
            }
        }
    }
}

/** Lupa sandi langkah 1: cari akun lewat NIP atau email, lalu tampilkan pilihan tujuan kode. */
class ForgotPasswordFragment : BaseFragment(R.layout.fragment_forgot_password) {
    override fun onReady(view: View) {
        val input = view.findViewById<EditText>(R.id.etUsername)
        input.setText("") // sample text from the design
        val button = view.findViewById<Button>(R.id.btnSend)
        button.setOnClickListener {
            val login = input.text.toString().trim()
            if (login.isEmpty()) {
                toast(R.string.forgot_fill)
                return@setOnClickListener
            }
            button.isEnabled = false
            button.setText(R.string.login_loading)
            launch {
                when (val r = call { otpOptions(mapOf("login" to login)) }) {
                    is ApiResult.Ok -> go(R.id.forgotMethodFragment, bundleOf(
                        "login" to login, "email" to r.value.email,
                        "whatsapp" to r.value.whatsapp, "whatsappNote" to r.value.whatsappNote,
                    ))
                    is ApiResult.Failed -> alert(r.message)
                    ApiResult.Offline -> alert(getString(R.string.msg_server_unreachable))
                }
                button.isEnabled = true
                button.setText(R.string.forgot_next)
            }
        }
        view.onClick(R.id.tvBackToLogin) { backTo(R.id.loginFragment) }
    }
}

/** Lupa sandi langkah 2: kode lewat WhatsApp, kode lewat email, atau tautan email seperti dulu. */
class ForgotMethodFragment : BaseFragment(R.layout.fragment_forgot_method) {
    private var busy = false

    override fun onReady(view: View) {
        val args = requireArguments()
        val login = args.getString("login").orEmpty()
        val whatsapp = args.getString("whatsapp")
        view.findViewById<TextView>(R.id.tvEmail).text = args.getString("email")
        view.findViewById<TextView>(R.id.tvWhatsapp).text = whatsapp ?: args.getString("whatsappNote")
        // Tanpa nomor atau tanpa Fonnte, pilihan WhatsApp tetap terlihat (dengan alasannya) tapi tidak bisa ditekan.
        view.findViewById<View>(R.id.cardWhatsapp).apply {
            alpha = if (whatsapp == null) 0.5f else 1f
            setOnClickListener { if (whatsapp != null) send(login, "whatsapp") }
        }
        view.onClick(R.id.cardEmail) { send(login, "email") }
        view.onClick(R.id.tvEmailLink) { sendLink(login) }
    }

    private fun send(login: String, channel: String) {
        if (busy) return
        busy = true
        toast(R.string.forgot_sending)
        launch {
            when (val r = call { otpSend(mapOf("login" to login, "channel" to channel)) }) {
                is ApiResult.Ok -> go(R.id.forgotOtpFragment, bundleOf(
                    "login" to login, "channel" to channel, "sentTo" to r.value.sentTo, "resendIn" to r.value.resendIn,
                ))
                // Kode yang sama baru saja dikirim dan masih berlaku: langsung ke layar isi kode.
                is ApiResult.Failed -> if (r.code == 429 && r.body?.get("channel")?.asString == channel) {
                    toast(r.message)
                    go(R.id.forgotOtpFragment, bundleOf(
                        "login" to login, "channel" to channel,
                        "sentTo" to r.body.get("sent_to")?.asString, "resendIn" to (r.body.get("resend_in")?.asInt ?: 60),
                    ))
                } else alert(r.message)
                ApiResult.Offline -> alert(getString(R.string.msg_server_unreachable))
            }
            busy = false
        }
    }

    private fun sendLink(login: String) {
        if (busy) return
        busy = true
        launch {
            when (val r = call { forgotPassword(mapOf("login" to login)) }) {
                is ApiResult.Ok -> go(R.id.resetSentFragment, bundleOf("email" to r.value.email, "login" to login))
                is ApiResult.Failed -> alert(r.message)
                ApiResult.Offline -> alert(getString(R.string.msg_server_unreachable))
            }
            busy = false
        }
    }
}

/** Lupa sandi langkah 3: ketik kode 6 angka dan kata sandi baru, lalu kembali ke halaman masuk. */
class ForgotOtpFragment : BaseFragment(R.layout.fragment_forgot_otp) {
    override fun onReady(view: View) {
        val args = requireArguments()
        val login = args.getString("login").orEmpty()
        val channel = args.getString("channel").orEmpty()
        view.findViewById<TextView>(R.id.tvSentTo).text = getString(R.string.otp_sent_to, args.getString("sentTo"))
        val code = view.findViewById<EditText>(R.id.etCode)
        val password = view.findViewById<EditText>(R.id.etPassword)
        val password2 = view.findViewById<EditText>(R.id.etPassword2)

        // Ikon mata menampilkan atau menyembunyikan kedua kolom kata sandi sekaligus.
        val toggle = view.findViewById<ImageView>(R.id.btnTogglePassword)
        view.onClick(R.id.btnTogglePassword) {
            val hidden = password.transformationMethod is PasswordTransformationMethod
            listOf(password, password2).forEach {
                it.transformationMethod =
                    if (hidden) HideReturnsTransformationMethod.getInstance() else PasswordTransformationMethod.getInstance()
                it.setSelection(it.text.length)
            }
            toggle.setImageResource(if (hidden) R.drawable.ic_eye_off else R.drawable.ic_eye)
        }

        val resend = view.findViewById<TextView>(R.id.tvResend)
        countdown(resend, args.getInt("resendIn", 60))
        resend.setOnClickListener {
            resend.isEnabled = false
            launch {
                when (val r = call { otpSend(mapOf("login" to login, "channel" to channel)) }) {
                    is ApiResult.Ok -> { toast(r.value.message); countdown(resend, r.value.resendIn) }
                    is ApiResult.Failed -> { alert(r.message); resend.isEnabled = true }
                    ApiResult.Offline -> { alert(getString(R.string.msg_server_unreachable)); resend.isEnabled = true }
                }
            }
        }

        val button = view.findViewById<Button>(R.id.btnSave)
        button.setOnClickListener {
            val c = code.text.toString().trim()
            val p = password.text.toString()
            when {
                c.length != 6 -> { toast(R.string.otp_fill_code); return@setOnClickListener }
                p.length < 8 -> { toast(R.string.otp_fill_password); return@setOnClickListener }
                p != password2.text.toString() -> { toast(R.string.otp_mismatch); return@setOnClickListener }
            }
            button.isEnabled = false
            button.setText(R.string.login_loading)
            launch {
                val body = mapOf("login" to login, "code" to c, "password" to p, "password_confirmation" to p)
                when (val r = call { otpReset(body) }) {
                    is ApiResult.Ok -> {
                        android.app.AlertDialog.Builder(requireContext())
                            .setTitle(R.string.otp_done_title)
                            .setMessage(R.string.otp_done_body)
                            .setCancelable(false)
                            .setPositiveButton(R.string.otp_done_ok) { _, _ -> backTo(R.id.loginFragment) }
                            .show()
                        return@launch
                    }
                    is ApiResult.Failed -> alert(r.message)
                    ApiResult.Offline -> alert(getString(R.string.msg_server_unreachable))
                }
                button.isEnabled = true
                button.setText(R.string.otp_save)
            }
        }
    }

    private fun countdown(resend: TextView, seconds: Int) = launch {
        resend.isEnabled = false
        resend.alpha = 0.5f // redup selama belum bisa ditekan
        for (s in seconds downTo 1) {
            resend.text = getString(R.string.otp_resend_wait, s)
            kotlinx.coroutines.delay(1000)
        }
        resend.setText(R.string.otp_resend)
        resend.isEnabled = true
        resend.alpha = 1f
    }
}

/** "Cek email kamu": shows the (masked) address the link really went to, with a resend button after 60 s. */
class ResetSentFragment : BaseFragment(R.layout.fragment_reset_sent) {
    override fun onReady(view: View) {
        val email = arguments?.getString("email").orEmpty()
        val login = arguments?.getString("login").orEmpty()
        view.findViewById<TextView>(R.id.tvSentTo).text = getString(R.string.reset_sent_tautan_atur_ulang_kata, email)
        view.onClick(R.id.btnBackToLogin) { backTo(R.id.loginFragment) }
        val resend = view.findViewById<TextView>(R.id.tvResend)
        countdown(resend)
        resend.setOnClickListener {
            resend.isEnabled = false
            launch {
                when (val r = call { forgotPassword(mapOf("login" to login)) }) {
                    is ApiResult.Ok -> { toast(r.value.message); countdown(resend) }
                    is ApiResult.Failed -> { alert(r.message); resend.isEnabled = true }
                    ApiResult.Offline -> { alert(getString(R.string.msg_server_unreachable)); resend.isEnabled = true }
                }
            }
        }
    }

    private fun countdown(resend: TextView) = launch {
        resend.isEnabled = false
        for (s in 60 downTo 1) {
            resend.text = getString(R.string.reset_sent_resend_wait, s)
            kotlinx.coroutines.delay(1000)
        }
        resend.setText(R.string.reset_sent_resend)
        resend.isEnabled = true
    }
}
