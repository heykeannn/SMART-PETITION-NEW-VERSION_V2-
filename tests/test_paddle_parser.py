import unittest
import sys
from pathlib import Path
import types

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
# Parser tests do not initialize Paddle models or perform model-host checks.
stub = types.ModuleType("paddleocr")
stub.PaddleOCR = object
sys.modules.setdefault("paddleocr", stub)
from ocr_service.app import parse_rows


def word(text, x, y, confidence=0.95, width=28):
    return {"text": text, "confidence": confidence, "left": x, "top": y,
            "right": x + width, "bottom": y + 12, "cx": x + width / 2, "cy": y + 6}


class PaddleTableParserTest(unittest.TestCase):
    def test_multiple_terms_blank_completion_and_spaced_subject_code(self):
        words = [
            word("First Semester", 300, 0, width=100), word("2024-2025", 420, 0, width=75),
            word("Grade", 90, 30), word("Comp.", 190, 30), word("Code", 290, 30),
            word("Sec.", 390, 30), word("Description", 490, 30, width=90),
            word("1.75", 90, 60), word("IT", 290, 60), word("223", 320, 60),
            word("A", 390, 60), word("Programming", 490, 60, width=100),
            word("Second Semester", 300, 100, width=120), word("2024-2025", 440, 100, width=75),
            word("2.00", 90, 130), word("CS", 290, 130), word("101", 320, 130),
            word("B", 390, 130), word("Computing", 490, 130, width=90),
        ]
        rows = parse_rows(words)
        self.assertEqual(len(rows), 2)
        self.assertEqual(rows[0]["subject_code"], "IT 223")
        self.assertEqual(rows[0]["completion_grade"], "")
        self.assertEqual(rows[0]["semester"], "First Semester")
        self.assertEqual(rows[1]["semester"], "Second Semester")
        self.assertEqual(rows[1]["academic_year"], "2024-2025")
        self.assertEqual(rows[1]["grade"], "2.00")

    def test_partial_metadata_is_never_inferred(self):
        words = [word("Grade", 90, 0), word("Code", 290, 0), word("Description", 490, 0, width=90),
                 word("INC", 90, 30), word("IT223", 290, 30), word("Operating Systems", 490, 30, width=120)]
        rows = parse_rows(words)
        self.assertEqual(len(rows), 1)
        self.assertEqual(rows[0]["academic_year"], "")
        self.assertEqual(rows[0]["semester"], "")
        self.assertEqual(rows[0]["grade"], "INC")

    def test_portal_term_banners_are_filtered_without_dropping_incomplete_course_rows(self):
        words = [
            word("Grade", 90, 0), word("Code", 290, 0), word("Description", 490, 0, width=90),
            word("Course:", 490, 30), word("OC", 520, 30), word("BSIT", 550, 30),
            word("AY:", 590, 30), word("2023-2024", 620, 30, width=60), word("Sem:", 700, 30), word("2", 740, 30),
            word("IT", 290, 60), word("223", 320, 60), word("Programming", 490, 60, width=100),
        ]
        rows = parse_rows(words)
        self.assertEqual(len(rows), 1)
        self.assertEqual(rows[0]["subject_code"], "IT 223")
        self.assertEqual(rows[0]["grade"], "")


if __name__ == "__main__":
    unittest.main()
