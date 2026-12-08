import logging

from aiogram import Router, types
from aiogram.filters import Command, CommandObject
import httpx

from app.services.siakad_service import confirm_telegram_link

router = Router()
logger = logging.getLogger(__name__)


@router.message(Command("start", "id", "chatid", "myid"))
async def start_handler(message: types.Message, command: CommandObject):
    if command.command == "start" and command.args:
        if message.chat.type != "private":
            await message.answer("Untuk keamanan, tautkan akun melalui chat pribadi dengan bot ini.")
            return

        try:
            linked = await confirm_telegram_link(command.args, message.chat.id)
        except RuntimeError:
            logger.error("Konfigurasi koneksi internal SIAKAD untuk verifikasi Telegram belum lengkap.")
            await message.answer("Layanan tautan Telegram belum dikonfigurasi. Hubungi administrator.")
            return
        except httpx.HTTPError:
            logger.exception("SIAKAD tidak dapat memverifikasi tautan Telegram.")
            await message.answer("Verifikasi belum berhasil karena SIAKAD tidak merespons. Coba lagi.")
            return

        if linked:
            await message.answer("✅ Akun Telegram berhasil diverifikasi dan ditautkan ke SIAKAD.")
        else:
            await message.answer("Kode tautan tidak valid, sudah dipakai, atau kedaluwarsa. Buat kode baru dari profil SIAKAD.")
        return

    chat_id = message.chat.id
    user_name = message.from_user.full_name if message.from_user else "Pengguna"

    text = (
        f"👋 Halo <b>{user_name}</b>!\n\n"
        f"Selamat datang di <b>Telegram Gateway SIAKAD</b>.\n\n"
        f"🆔 <b>Chat ID Anda:</b>\n"
        f"<code>{chat_id}</code> (klik untuk menyalin)\n\n"
        f"Untuk menautkan akun dengan aman, buat kode dari menu Profil SIAKAD lalu kirim "
        f"<code>/start KODE</code> di chat pribadi ini. Jangan bagikan kode tersebut."
    )
    await message.answer(text, parse_mode="HTML")


@router.message(Command("help"))
async def help_handler(message: types.Message):
    help_text = (
        "ℹ️ <b>Bantuan Telegram Gateway SIAKAD</b>\n\n"
        "Perintah yang tersedia:\n"
        "• /start - Menampilkan panduan tautan akun SIAKAD\n"
        "• /start KODE - Memverifikasi dan menautkan akun SIAKAD Anda\n"
        "• /id atau /myid - Menampilkan Chat ID Telegram Anda\n"
        "• /help - Menampilkan pesan bantuan ini\n\n"
        "Kode tautan hanya berlaku 10 menit dan harus dikirim melalui chat pribadi."
    )
    await message.answer(help_text, parse_mode="HTML")
