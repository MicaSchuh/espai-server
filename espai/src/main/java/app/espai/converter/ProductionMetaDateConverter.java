package app.espai.converter;

import jakarta.faces.application.FacesMessage;
import jakarta.faces.component.UIComponent;
import jakarta.faces.context.FacesContext;
import jakarta.faces.convert.Converter;
import jakarta.faces.convert.ConverterException;
import jakarta.faces.convert.FacesConverter;
import java.time.LocalDate;
import java.time.LocalDateTime;
import java.time.format.DateTimeFormatter;
import java.time.format.DateTimeParseException;
import java.time.format.ResolverStyle;
import java.time.temporal.TemporalAccessor;
import java.util.Locale;

@FacesConverter("productionMetaDate")
public class ProductionMetaDateConverter implements Converter<TemporalAccessor> {

  private static final DateTimeFormatter DATE = DateTimeFormatter
          .ofPattern("dd.MM.uuuu", Locale.ROOT).withResolverStyle(ResolverStyle.STRICT);
  private static final DateTimeFormatter DATE_TIME = DateTimeFormatter
          .ofPattern("dd.MM.uuuu HH:mm", Locale.ROOT).withResolverStyle(ResolverStyle.STRICT);

  @Override
  public TemporalAccessor getAsObject(FacesContext context, UIComponent component, String value) {
    if (value == null || value.isBlank()) {
      return null;
    }

    boolean withTime = Boolean.TRUE.equals(component.getAttributes().get("withTime"));
    try {
      if (withTime) {
        return LocalDateTime.parse(value.strip(), DATE_TIME);
      }
      return LocalDate.parse(value.strip(), DATE);
    } catch (DateTimeParseException ex) {
      String label = (String) component.getAttributes().get("label");
      String format = withTime ? "TT.MM.JJJJ HH:MM" : "TT.MM.JJJJ";
      String message = "Bitte für „" + label + "“ einen gültigen Wert im Format " + format + " eingeben.";
      throw new ConverterException(new FacesMessage(FacesMessage.SEVERITY_ERROR, message, null), ex);
    }
  }

  @Override
  public String getAsString(FacesContext context, UIComponent component, TemporalAccessor value) {
    if (value == null) {
      return "";
    }
    return (value instanceof LocalDateTime ? DATE_TIME : DATE).format(value);
  }
}
