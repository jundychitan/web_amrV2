#!/usr/bin/env python3
"""
Read an AHT25 temperature/humidity sensor every 5 seconds and show the
values on a 20x4 character LCD with a PCF8574 I2C backpack.

Wiring (Raspberry Pi, both devices share the I2C bus):
    VCC -> 3.3V (AHT25) / 5V (LCD backpack)
    GND -> GND
    SDA -> GPIO2 (pin 3)
    SCL -> GPIO3 (pin 5)

Setup:
    sudo raspi-config        # Interface Options -> I2C -> Enable
    pip3 install smbus2
    i2cdetect -y 1           # AHT25 shows at 0x38, LCD usually 0x27 or 0x3F

Run:
    python3 aht25_lcd.py
"""

import time
from datetime import datetime

from smbus2 import SMBus, i2c_msg

I2C_BUS = 1
AHT25_ADDR = 0x38
LCD_ADDR = 0x27          # change to 0x3F if your backpack uses that address
READ_INTERVAL = 5        # seconds


# --------------------------------------------------------------------------
# AHT25 sensor
# --------------------------------------------------------------------------
class AHT25:
    def __init__(self, bus, addr=AHT25_ADDR):
        self.bus = bus
        self.addr = addr
        time.sleep(0.1)  # sensor needs ~100 ms after power-up
        if not (self._status() & 0x08):          # not calibrated yet
            self.bus.i2c_rdwr(i2c_msg.write(self.addr, [0xBE, 0x08, 0x00]))
            time.sleep(0.01)

    def _status(self):
        msg = i2c_msg.read(self.addr, 1)
        self.bus.i2c_rdwr(msg)
        return list(msg)[0]

    @staticmethod
    def _crc8(data):
        crc = 0xFF
        for byte in data:
            crc ^= byte
            for _ in range(8):
                crc = ((crc << 1) ^ 0x31) & 0xFF if crc & 0x80 else (crc << 1) & 0xFF
        return crc

    def read(self):
        """Return (temperature_C, humidity_percent)."""
        self.bus.i2c_rdwr(i2c_msg.write(self.addr, [0xAC, 0x33, 0x00]))
        time.sleep(0.08)  # measurement takes ~80 ms

        for _ in range(10):
            msg = i2c_msg.read(self.addr, 7)
            self.bus.i2c_rdwr(msg)
            data = list(msg)
            if not (data[0] & 0x80):             # busy bit cleared
                break
            time.sleep(0.01)
        else:
            raise RuntimeError("AHT25 stayed busy")

        if self._crc8(data[:6]) != data[6]:
            raise RuntimeError("AHT25 CRC mismatch")

        raw_hum = (data[1] << 12) | (data[2] << 4) | (data[3] >> 4)
        raw_temp = ((data[3] & 0x0F) << 16) | (data[4] << 8) | data[5]

        humidity = raw_hum * 100.0 / 1048576
        temperature = raw_temp * 200.0 / 1048576 - 50
        return temperature, humidity


# --------------------------------------------------------------------------
# 20x4 LCD (HD44780 via PCF8574 I2C backpack, 4-bit mode)
# --------------------------------------------------------------------------
class LCD2004:
    COLS = 20
    ROW_OFFSETS = (0x00, 0x40, 0x14, 0x54)

    BACKLIGHT = 0x08
    ENABLE = 0x04
    RS = 0x01

    def __init__(self, bus, addr=LCD_ADDR):
        self.bus = bus
        self.addr = addr
        time.sleep(0.05)
        # Init sequence to force 4-bit mode
        for nibble in (0x30, 0x30, 0x30, 0x20):
            self._write4(nibble)
            time.sleep(0.005)
        self._cmd(0x28)   # 4-bit, 2-line (4-line uses same setting), 5x8 font
        self._cmd(0x0C)   # display on, cursor off, blink off
        self._cmd(0x06)   # entry mode: left to right
        self.clear()

    def _expander(self, value):
        self.bus.write_byte(self.addr, value | self.BACKLIGHT)

    def _write4(self, value):
        self._expander(value)
        self._expander(value | self.ENABLE)
        time.sleep(0.0005)
        self._expander(value & ~self.ENABLE)
        time.sleep(0.0001)

    def _send(self, value, mode=0):
        self._write4(mode | (value & 0xF0))
        self._write4(mode | ((value << 4) & 0xF0))

    def _cmd(self, value):
        self._send(value, 0)

    def clear(self):
        self._cmd(0x01)
        time.sleep(0.002)

    def write_line(self, row, text):
        """Write text to a row (0-3), padded/truncated to 20 chars."""
        self._cmd(0x80 | self.ROW_OFFSETS[row])
        for ch in text.ljust(self.COLS)[:self.COLS]:
            self._send(ord(ch), self.RS)


# --------------------------------------------------------------------------
# Main loop
# --------------------------------------------------------------------------
def main():
    with SMBus(I2C_BUS) as bus:
        lcd = LCD2004(bus)
        lcd.write_line(0, "AHT25 Monitor")
        lcd.write_line(1, "Starting...")
        sensor = AHT25(bus)

        while True:
            now = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
            try:
                temp, hum = sensor.read()
                lcd.write_line(0, "  AHT25 Monitor")
                # chr(223) is the degree symbol on HD44780 displays
                lcd.write_line(1, f"Temp : {temp:6.1f} {chr(223)}C")
                lcd.write_line(2, f"Humid: {hum:6.1f} %RH")
                lcd.write_line(3, now)
                print(f"{now}  Temp: {temp:.1f} C  Humidity: {hum:.1f} %")
            except (OSError, RuntimeError) as err:
                lcd.write_line(1, "Sensor error!")
                lcd.write_line(2, str(err)[:20])
                lcd.write_line(3, now)
                print(f"{now}  Error: {err}")

            time.sleep(READ_INTERVAL)


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        print("\nStopped.")
