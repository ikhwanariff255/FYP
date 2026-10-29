/*
 * ESP32 Pond Sensor -> MQTT (pond/sensor/data)
 *
 * Wiring
 *   DS18B20 temperature : DATA -> GPIO16 (RX2), 4.7k pull-up DATA to 3.3V
 *   Turbidity (analog)  : AOUT -> GPIO34 (via voltage divider if module is 5V)
 *   pH (PH-4502C etc.)  : PO   -> GPIO35 (via voltage divider if module is 5V)
 *
 * ESP32 ADC pins take max 3.3V. For 5V modules use a divider,
 * e.g. 10k (top) + 20k (bottom) -> ratio 1.5, and set the *_DIVIDER below.
 *
 * Libraries (Arduino Library Manager):
 *   PubSubClient (Nick O'Leary), OneWire, DallasTemperature
 *
 * Payload (matches app/Console/Commands/SubscribeToMqtt.php):
 *   {"mac_address":"AA:BB:CC:DD:EE:FF","temperature":28.50,"ph_level":7.12,"turbidity":12.3}
 *
 * The MAC printed on Serial at boot must be registered in pond_devices.mac_address.
 */

#include <WiFi.h>
#include <PubSubClient.h>
#include <OneWire.h>
#include <DallasTemperature.h>
#include <esp_mac.h>

// ---------- WiFi / MQTT ----------
const char* WIFI_SSID     = "YOUR_WIFI";
const char* WIFI_PASSWORD = "YOUR_WIFI_PASSWORD";

const char* MQTT_HOST     = "52.65.103.121";
const uint16_t MQTT_PORT  = 1883;
const char* MQTT_USER     = "YOUR_MQTT_USER";
const char* MQTT_PASS     = "YOUR_MQTT_PASSWORD";
const char* MQTT_TOPIC    = "pond/sensor/data";

// Kosongkan ("") untuk guna MAC sebenar cip. Isi untuk guna MAC yang sudah ada dalam pangkalan data.
const char* DEVICE_MAC    = "AA:BB:CC:DD:EE:FF";

const unsigned long PUBLISH_INTERVAL_MS = 60000;  // hantar setiap 60 saat

// ---------- Pins ----------
#define TEMP_PIN       16   // RX2
#define TURBIDITY_PIN  34
#define PH_PIN         35

// ---------- Calibration ----------
// Nisbah pembahagi voltan (V_sensor / V_adc). 1.0 jika tiada pembahagi.
const float TURBIDITY_DIVIDER = 1.5;
const float PH_DIVIDER        = 1.5;

// pH: ukur voltan modul (V_sensor, selepas darab divider) dalam larutan buffer
// pH 7 dan pH 4, kemudian masukkan di sini.
const float PH7_VOLTAGE = 2.50;
const float PH4_VOLTAGE = 3.05;

// Turbidity: offset untuk laras supaya air jernih ~0 NTU.
const float TURBIDITY_OFFSET_V = 0.0;

// ---------- Objects ----------
OneWire oneWire(TEMP_PIN);
DallasTemperature tempSensor(&oneWire);
WiFiClient espClient;
PubSubClient mqtt(espClient);

String macAddress;
unsigned long lastPublish = 0;

// Baca ADC beberapa kali, buang nilai ekstrem, pulangkan purata dalam volt
float readVoltage(int pin) {
  const int N = 20;
  uint32_t samples[N];
  for (int i = 0; i < N; i++) {
    samples[i] = analogReadMilliVolts(pin);
    delay(10);
  }
  // susun (insertion sort)
  for (int i = 1; i < N; i++) {
    uint32_t key = samples[i];
    int j = i - 1;
    while (j >= 0 && samples[j] > key) { samples[j + 1] = samples[j]; j--; }
    samples[j + 1] = key;
  }
  uint32_t sum = 0;
  for (int i = 4; i < N - 4; i++) sum += samples[i];
  return (sum / float(N - 8)) / 1000.0;
}

float readTemperature() {
  tempSensor.requestTemperatures();
  float t = tempSensor.getTempCByIndex(0);
  if (t == DEVICE_DISCONNECTED_C || t < -50 || t > 100) return NAN;
  return t;
}

float readPH() {
  float v = readVoltage(PH_PIN) * PH_DIVIDER;
  float slope = (PH4_VOLTAGE - PH7_VOLTAGE) / 3.0;  // volt per unit pH
  float ph = 7.0 - (v - PH7_VOLTAGE) / slope;
  return constrain(ph, 0.0, 14.0);
}

float readTurbidity() {
  // Formula DFRobot SEN0189 (voltan pada skala 5V)
  float v = readVoltage(TURBIDITY_PIN) * TURBIDITY_DIVIDER + TURBIDITY_OFFSET_V;
  if (v >= 4.2) return 0.0;
  if (v < 2.5) return 3000.0;
  float ntu = -1120.4 * v * v + 5742.3 * v - 4352.9;
  return constrain(ntu, 0.0, 3000.0);
}

void connectWiFi() {
  if (WiFi.status() == WL_CONNECTED) return;
  Serial.printf("Connecting to WiFi %s", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  unsigned long start = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - start < 20000) {
    delay(500);
    Serial.print(".");
  }
  Serial.println(WiFi.status() == WL_CONNECTED ? " OK" : " FAILED");
  if (WiFi.status() == WL_CONNECTED) {
    Serial.print("IP: ");
    Serial.println(WiFi.localIP());
  }
}

void connectMQTT() {
  if (mqtt.connected() || WiFi.status() != WL_CONNECTED) return;
  String clientId = "esp32-" + macAddress;
  clientId.replace(":", "");
  Serial.printf("Connecting to MQTT %s:%d... ", MQTT_HOST, MQTT_PORT);
  if (mqtt.connect(clientId.c_str(), MQTT_USER, MQTT_PASS)) {
    Serial.println("OK");
  } else {
    Serial.printf("FAILED rc=%d\n", mqtt.state());
  }
}

void publishReading() {
  // Voltan sensor untuk kalibrasi (selepas darab divider)
  Serial.printf("pH V=%.3f  Turbidity V=%.3f\n",
                readVoltage(PH_PIN) * PH_DIVIDER,
                readVoltage(TURBIDITY_PIN) * TURBIDITY_DIVIDER);

  float temperature = readTemperature();
  float ph          = readPH();
  float turbidity   = readTurbidity();

  if (isnan(temperature)) {
    Serial.println("DS18B20 not detected, skip publish");
    return;
  }

  char payload[160];
  snprintf(payload, sizeof(payload),
           "{\"mac_address\":\"%s\",\"temperature\":%.2f,\"ph_level\":%.2f,\"turbidity\":%.1f}",
           macAddress.c_str(), temperature, ph, turbidity);

  bool ok = mqtt.publish(MQTT_TOPIC, payload);
  Serial.printf("%s %s\n", ok ? "Sent:" : "Publish FAILED:", payload);
}

void setup() {
  Serial.begin(115200);
  delay(500);

  analogReadResolution(12);
  analogSetPinAttenuation(TURBIDITY_PIN, ADC_11db);  // julat ~0-3.1V
  analogSetPinAttenuation(PH_PIN, ADC_11db);

  tempSensor.begin();

  // Baca MAC terus dari eFuse (WiFi.macAddress() pulangkan 00:00:.. sebelum WiFi mula pada core 3.x)
  uint8_t mac[6];
  esp_read_mac(mac, ESP_MAC_WIFI_STA);
  char macStr[18];
  snprintf(macStr, sizeof(macStr), "%02X:%02X:%02X:%02X:%02X:%02X",
           mac[0], mac[1], mac[2], mac[3], mac[4], mac[5]);
  macAddress = strlen(DEVICE_MAC) > 0 ? String(DEVICE_MAC) : String(macStr);
  Serial.print("MAC address (daftar dalam sistem): ");
  Serial.println(macAddress);

  mqtt.setServer(MQTT_HOST, MQTT_PORT);
  mqtt.setBufferSize(256);

  connectWiFi();
  connectMQTT();
}

void loop() {
  connectWiFi();
  connectMQTT();
  mqtt.loop();

  if (mqtt.connected() && (lastPublish == 0 || millis() - lastPublish >= PUBLISH_INTERVAL_MS)) {
    lastPublish = millis();
    publishReading();
  }

  delay(100);
}
