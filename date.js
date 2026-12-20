// Date Class
class Date2 {
  constructor(day, month, year, unixDays) {
    this.day = day;
    this.month = month;
    this.year = year;
    this.unixDays = unixDays;
  }

  static stringToDate(str) {
    let parts = str.split("-");
    if (parts.length < 2) return;
    let year = parseInt(parts[0].trim());
    let month = parseInt(parts[1].trim());
    let day = parseInt(parts[2].trim());
    let unixDays = Date2.getUnixDays(day, month, year);
    if (!Date2.isValidDate(day, month, year)) return false;
    return new Date2(day, month, year, unixDays);
  }

  static isValidDate(day, month, year) {
    if (day < 1 || day > Date2.getDaysOfMonth(month, year)) return false;
    if (month < 1 || month > 12) return false;
    if (year < 1970 || year > 2100) return false;
    return true;
  }

  static getUnixDays(day, month, year) {
    let d = 1;
    let m = 1;
    let y = 1970;
    let days = 0;
    while (y < year) {
      days += Date2.getDaysOfYear(y);
      y++;
    }
    while (m < month) {
      days += Date2.getDaysOfMonth(m, year);
      m++;
    }
    days += day-d;
    return days;
  }

  static getDaysOfYear(year) {
    return Date2.isLeapYear(year) ? 366 : 365;
  }

  static getDaysOfMonth(month, year) {
    let months = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    if (Date2.isLeapYear(year)) months[1] = 29;
    return months[month-1];
  }

  static isLeapYear(year) {
    if (year%100 == 0) return (year%400 == 0);
    return (year%4 == 0);
  }

  static unixDaysToDate(unixDays) {
    let tmp = unixDays;
    let m = 1;
    let y = 1970;
    while (tmp >= Date2.getDaysOfYear(y)) {
      tmp -= Date2.getDaysOfYear(y);
      y++;
    }
    while (tmp >= Date2.getDaysOfMonth(m, y)) {
      tmp -= Date2.getDaysOfMonth(m, y);
      m++;
    }
    return new Date2(tmp+1, m, y, unixDays);
  }

  static toReadableString(date) {
    let months = "Januar Februar März April Mai Juni Juli August September Oktober November Dezember".split(" ");
    return date.day + ". " + months[date.month-1];
  }

  static toString(date) {
    //return Date2.fillZero(date.day) + "." + Date2.fillZero(date.month) + "." + date.year;
    return date.year + "-" + String(date.month).padStart(2, '0') + "-" + String(date.day).padStart(2, '0')
  }

  static fillZero(n) {
    if (n < 10) return "0"+n;
    return n;
  }
}
