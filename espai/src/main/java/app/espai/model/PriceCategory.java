/**
 * This software was created with xprs. 
 * Have a look at https://xprs.rocks/ for more details.
 */

package app.espai.model;

import jakarta.persistence.Entity;
import java.util.Comparator;
import java.util.Objects;

/**
 * Model class for priceCategory
 */
@Entity
public class PriceCategory extends AbstractPriceCategory {

  private static final long serialVersionUID = 1L;
  
  public static Comparator<PriceCategory> DEFAULT_ORDER = new Comparator<>() {
    @Override
    public int compare(PriceCategory o1, PriceCategory o2) {
      if (o1.getPosition() == null) {
        return 1;
      }

      if (o2.getPosition() == null) {
        return -1;
      }

      if (Objects.equals(o1.getPosition(), o2.getPosition())) {
        return String.CASE_INSENSITIVE_ORDER.compare(o1.getName(), o2.getName());
      }

      return (o1.getPosition() < o2.getPosition()) ? -1 : 1;
    }
  };
  
}